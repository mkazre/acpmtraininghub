<?php

namespace App\Livewire;

use App\Mail\FormSubmissionMail;
use App\Models\Company;
use App\Models\Course;
use App\Models\FormDefinition;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Commerce\CartService;
use App\Services\CompanyService;
use App\Services\KnownPerson;
use App\Services\Memberships;
use App\Support\FormEngine;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** A form built in the admin panel, shown one step at a time. */
class FormWizard extends Component
{
    public int $formId;

    /** The programme the learner was about to take up, if any. */
    public string $for = '';

    public array $answers = [];

    public int $step = 0;

    public ?string $finished = null;

    public function mount(FormDefinition $form, string $for = ''): void
    {
        abort_unless($form->is_active, 404);
        $this->formId = $form->id;
        $this->for = $for;
        $this->answers = FormEngine::prefill($form, auth()->user());
        foreach ((array) $form->fields as $item) {
            if (($item['type'] ?? '') === 'group' && ! empty($item['name']) && empty($this->answers[$item['name']]) && (int) ($item['min_rows'] ?? 1) > 0) {
                $this->answers[$item['name']] = [[]]; // one empty row to start with
            }
        }
    }

    public function form(): FormDefinition
    {
        return FormDefinition::findOrFail($this->formId);
    }

    /** The steps with something to show. A step whose fields are all hidden, like "create a password" for a signed-in learner, is skipped. */
    public function steps(): array
    {
        $steps = array_values(array_filter(FormEngine::steps($this->form()), fn ($s) => collect($s['items'])->contains(fn ($i) => FormEngine::visible($i, $this->answers))));

        return $steps ?: FormEngine::steps($this->form());
    }

    public function next(): void
    {
        $this->check($this->step);
        $this->step = min($this->step + 1, count($this->steps()) - 1);
        $this->dispatch('form-step');
    }

    public function back(): void
    {
        $this->step = max(0, $this->step - 1);
        $this->dispatch('form-step');
    }

    public function addRow(string $group): void
    {
        $item = collect($this->form()->fields)->firstWhere('name', $group);
        $rows = array_values((array) ($this->answers[$group] ?? []));
        if ($item && count($rows) < max(1, (int) ($item['max_rows'] ?? 10))) {
            $rows[] = [];
        }
        $this->answers[$group] = $rows;
    }

    public function removeRow(string $group, int $index): void
    {
        $rows = array_values((array) ($this->answers[$group] ?? []));
        unset($rows[$index]);
        $this->answers[$group] = array_values($rows);
    }

    public function submit(): mixed
    {
        $form = $this->form();
        foreach (array_keys($this->steps()) as $i) {
            $this->check($i, true);
        }
        $key = 'form-wizard:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('form', 'Too many tries. Please wait a minute and try again.');

            return null;
        }
        RateLimiter::hit($key, 60);

        $user = auth()->user();
        if (! $user && ($user = $this->createAccount($form)) === null) {
            return null; // an error is showing, or the person is being sent to sign in
        }

        $data = FormEngine::clean($form, $this->answers);
        $submission = $form->submissions()->create([
            'user_id' => $user?->exists ? $user->id : null, 'data' => $data,
            'ip' => request()->ip(), 'user_agent' => substr((string) request()->userAgent(), 0, 250),
        ]);
        if ($user?->exists) {
            FormEngine::saveToAccount($form, $data, $user);
        }
        $to = array_filter($form->notify_emails ?: []);
        if ($to) {
            rescue(fn () => Mail::to($to)->queue(new FormSubmissionMail($submission)), null, false);
        }
        Webhook::dispatchEvent('form.submitted', ['form' => $form->slug, 'data' => $data]);

        return $this->afterSending($form, $data, $user);
    }

    /** Checks one step. On the final check, errors send the learner back to the step they are on. */
    private function check(int $index, bool $jump = false): void
    {
        $step = $this->steps()[$index] ?? null;
        if (! $step) {
            return;
        }
        $rules = FormEngine::rules($step['items'], $this->answers);
        if (! $rules) {
            return;
        }
        $labels = [];
        foreach ($step['items'] as $item) {
            if (! empty($item['name'])) {
                $labels['answers.'.$item['name']] = mb_strtolower($item['label'] ?? $item['name']);
                foreach ((array) ($item['fields'] ?? []) as $sub) {
                    $labels['answers.'.$item['name'].'.*.'.($sub['name'] ?? '')] = mb_strtolower($sub['label'] ?? '');
                }
            }
        }
        try {
            $this->validate($rules, ['answers.*.accepted' => 'Please tick this box to go on.'], $labels);
        } catch (ValidationException $e) {
            if ($jump) {
                $this->step = $index;
            }
            throw $e;
        }
    }

    private function createAccount(FormDefinition $form): ?User
    {
        $emailItem = collect($form->fields)->first(fn ($i) => ($i['save_to'] ?? null) === 'email' && ! empty($i['name']));
        $passwordItem = collect($form->fields)->first(fn ($i) => ($i['type'] ?? null) === 'password' && ! empty($i['name']));
        if (! $emailItem || ! $passwordItem) {
            if (FormEngine::setting($form, 'account') === 'required') {
                $this->addError('form', 'Please sign in first.');

                return null;
            }

            return new User; // anyone may send this form without an account
        }
        $email = strtolower(trim((string) ($this->answers[$emailItem['name']] ?? '')));
        if (app(KnownPerson::class)->exists($email)) {
            // the address is on record already: the person signs in, or claims the account, and comes back
            session()->put('url.intended', $this->returnUrl());
            session()->put('register', ['type' => 'individual', 'email' => $email]);
            $this->redirectRoute('register.found');

            return null;
        }
        $values = [];
        foreach ((array) $form->fields as $item) {
            if (($to = $item['save_to'] ?? null) && in_array($to, ['first_name', 'last_name', 'phone', 'company', 'member_no', 'membership_grade', 'council', 'council_reg_no'], true)) {
                $values[$to] = $this->answers[$item['name']] ?? null;
            }
        }
        $user = User::create($values + [
            'first_name' => '', 'last_name' => '', 'email' => $email,
            'password' => Hash::make((string) $this->answers[$passwordItem['name']]),
            'is_member' => ! empty($values['member_no']) && ! Memberships::hasRegister(), // as on the sign-up page
        ]);
        $user->assignRole('learner');
        event(new Registered($user));
        Webhook::dispatchEvent('user.registered', ['email' => $user->email, 'name' => $user->name]);
        $guest = session()->getId();
        Auth::login($user);
        session()->regenerate();
        $user->forceFill(['active_session_id' => session()->getId(), 'last_login_at' => now()])->saveQuietly();
        rescue(fn () => app(CartService::class)->mergeGuestCart($guest, $user->id), null, false);

        return $user;
    }

    /** The rules set on the form decide what happens next; otherwise the learner carries on to the programme. */
    private function afterSending(FormDefinition $form, array $data, ?User $user): mixed
    {
        $stop = null;
        $go = null;
        foreach ((array) FormEngine::setting($form, 'rules', []) as $rule) {
            if (! FormEngine::visible(['show_if' => [$rule]], $data)) {
                continue;
            }
            match ($rule['action'] ?? '') {
                'join_company' => $user?->exists && $this->joinCompany($user, (string) ($data[$rule['company_field'] ?? ''] ?? '')),
                'redirect' => $go ??= $rule['url'] ?? null,
                'stop' => $stop ??= $rule['message'] ?? null,
                default => null,
            };
        }
        $course = $this->for !== '' ? Course::where('slug', $this->for)->first() : null;
        $message = $stop ?: ($form->success_message ?: 'Thank you.');

        if ($go) {
            return $this->redirect(url($go), navigate: false);
        }
        if ($course && ! $stop) {
            if ($course->isPurchasable()) {
                app(CartService::class)->addCourse($course);
                session()->flash('success', $form->success_message ?: 'Thank you. You can pay for the programme now.');

                return $this->redirectRoute('checkout');
            }
            session()->flash('success', $message);

            return $this->redirectRoute('courses.show', $course);
        }
        if ($course) {
            session()->flash('info', $message);

            return $this->redirectRoute('courses.show', $course);
        }
        if ($url = FormEngine::setting($form, 'redirect_url')) {
            session()->flash('success', $message);

            return $this->redirect(url($url));
        }
        $this->finished = $message;

        return null;
    }

    private function joinCompany(User $user, string $name): bool
    {
        $company = $name === '' ? null : Company::where('is_listed', true)->where('status', 'active')->where('name', $name)->first();
        if (! $company || $company->members()->where('user_id', $user->id)->exists()) {
            return false;
        }
        app(CompanyService::class)->requestToJoin($user, $company);

        return true;
    }

    private function returnUrl(): string
    {
        return route('forms.show', ['form' => $this->form()->slug] + ($this->for !== '' ? ['for' => $this->for] : []));
    }

    public function render()
    {
        $steps = $this->steps();

        return view('livewire.form-wizard', ['form' => $this->form(), 'steps' => $steps, 'current' => $steps[$this->step] ?? $steps[0], 'companies' => FormEngine::companies()]);
    }
}
