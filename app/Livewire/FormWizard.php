<?php

namespace App\Livewire;

use App\Mail\FormSubmissionMail;
use App\Models\Company;
use App\Models\Course;
use App\Models\FormDefinition;
use App\Models\FormDraft;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Candidacy\CandidacyService;
use App\Services\Commerce\CartService;
use App\Services\CompanyService;
use App\Services\KnownPerson;
use App\Services\Memberships;
use App\Services\ProgrammeSessions;
use App\Support\FormEngine;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** A form built in the admin panel, shown one step at a time. */
class FormWizard extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $formId;

    /** The programme the learner was about to take up, if any. */
    public string $for = '';

    public array $answers = [];

    public int $step = 0;

    public ?string $finished = null;

    /** Files being uploaded, by the answer they belong to ("." replaced by "__"). */
    public array $uploads = [];

    /** Files already kept for this form, by id. Only the server can add to this, so answers can never point at someone else's file. */
    #[Locked]
    public array $files = [];

    public ?string $savedAt = null;

    /** Forms that need an account and cannot make one themselves ask a visitor to sign in before they start, not after. */
    public bool $mustSignIn = false;

    /** Why this person may not send the form, when its "who may send it" rule leaves them out. */
    public ?string $refusal = null;

    public function mount(FormDefinition $form, string $for = ''): void
    {
        abort_unless($form->is_active, 404);
        $this->formId = $form->id;
        $this->for = $for;
        $user = auth()->user();
        $limited = ($form->settings['eligibility']['who'] ?? 'anyone') !== 'anyone';
        if (! $user && ($limited || (FormEngine::setting($form, 'account') === 'required' && ! $this->makesAccounts($form)))) {
            $this->mustSignIn = true;
            session()->put('url.intended', $this->returnUrl()); // signing in or registering brings them back here

            return;
        }
        if ($this->refusal = app(ProgrammeSessions::class)->formRefusal($form, $user)) {
            return;
        }
        $this->answers = FormEngine::prefill($form, $user);
        if (FormEngine::setting($form, 'remember') && $last = FormEngine::latest($form, $user)) {
            $this->files = (array) $last->files;
        }
        if ($user && ($resume = session()->pull('form-resume.'.$form->id))) {
            // back after signing in: carry on where they were, with their own account details filled in
            $this->answers = array_merge((array) $resume['answers'], array_filter($this->answers, fn ($v) => $v !== null && $v !== ''));
            $this->files = (array) $resume['files'] + $this->files;
            $this->step = (int) $resume['step'];
        } elseif ($user && FormEngine::setting($form, 'drafts') && $draft = FormDraft::where('form_definition_id', $form->id)->where('user_id', $user->id)->first()) {
            $this->answers = (array) $draft->data;
            $this->files = (array) $draft->files + $this->files;
            $this->step = (int) $draft->step;
            $this->savedAt = $draft->updated_at?->format('j M Y, H:i');
        }
        foreach (FormEngine::items($form) as $item) {
            if (($item['type'] ?? '') === 'group' && ! empty($item['name']) && empty($this->answers[$item['name']]) && (int) ($item['min_rows'] ?? 1) > 0) {
                $this->answers[$item['name']] = array_fill(0, max(1, (int) ($item['min_rows'] ?? 1)), []); // empty rows to start with
            }
        }
        $this->step = min($this->step, max(0, count($this->steps()) - 1));
    }

    public function form(): FormDefinition
    {
        return FormDefinition::findOrFail($this->formId);
    }

    /** The steps with something to show. A step whose fields are all hidden, like "create a password" for a signed-in learner, is skipped. */
    public function steps(): array
    {
        $all = FormEngine::steps($this->form());
        $steps = array_values(array_filter($all, fn ($s) => collect($s['items'])->contains(fn ($i) => FormEngine::visible($i, $this->answers))));

        return $steps ?: $all;
    }

    public function next(): void
    {
        $this->check($this->step);
        $this->step = min($this->step + 1, count($this->steps()) - 1);
        $this->autosave();
        $this->dispatch('form-step');
    }

    public function back(): void
    {
        $this->step = max(0, $this->step - 1);
        $this->dispatch('form-step');
    }

    public function goTo(int $index): void
    {
        // Steps already passed can be opened again; later ones only by going forward
        if ($index >= 0 && $index < $this->step) {
            $this->step = $index;
            $this->dispatch('form-step');
        }
    }

    public function addRow(string $group): void
    {
        $item = collect(FormEngine::items($this->form()))->firstWhere('name', $group);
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

    /** A file has finished uploading: check it against the field's settings and keep it privately. */
    public function updatedUploads(mixed $value, string $slot): void
    {
        $path = str_replace('__', '.', explode('.', $slot)[0]);
        $item = $this->itemAt($path);
        $incoming = array_values(array_filter(Arr::wrap($this->uploads[$slot] ?? []), fn ($f) => $f instanceof TemporaryUploadedFile));
        unset($this->uploads[$slot]);
        if (! $item || ($item['type'] ?? '') !== 'file' || ! $incoming) {
            return;
        }
        $current = array_values(array_filter((array) data_get($this->answers, $path, []), 'is_string'));
        $room = FormEngine::maxFiles($item) - count($current);
        $errorKey = 'answers.'.$path;
        if ($room <= 0) {
            $this->addError($errorKey, 'You can add up to '.FormEngine::maxFiles($item).' '.Str::plural('file', FormEngine::maxFiles($item)).' here. Remove one first.');

            return;
        }
        foreach (array_slice($incoming, 0, $room) as $file) {
            $check = Validator::make(['file' => $file], ['file' => ['file', 'max:'.(FormEngine::maxMegabytes($item) * 1024), 'mimes:'.implode(',', FormEngine::fileTypes($item))]],
                ['file.mimes' => 'Please upload one of these file types: '.implode(', ', FormEngine::fileTypes($item)).'.', 'file.max' => 'Each file can be up to '.FormEngine::maxMegabytes($item).' MB.']);
            if ($check->fails()) {
                $this->addError($errorKey, $check->errors()->first('file'));

                continue;
            }
            $id = (string) Str::uuid();
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
            $stored = $file->storeAs('form-uploads/'.$this->formId.'/'.now()->format('Y/m'), $id.'.'.$ext, 'local');
            $this->files[$id] = [
                'path' => $stored, 'name' => mb_substr($file->getClientOriginalName(), 0, 190), 'size' => $file->getSize(),
                'mime' => $file->getMimeType(), 'uploaded_at' => now()->toIso8601String(),
            ];
            $current[] = $id;
        }
        data_set($this->answers, $path, $current);
        if (count($incoming) > $room) {
            $this->addError($errorKey, 'Only the first '.$room.' '.Str::plural('file', $room).' were added.');
        }
    }

    public function removeFile(string $path, string $id): void
    {
        $current = array_values(array_filter((array) data_get($this->answers, $path, []), fn ($f) => $f !== $id));
        data_set($this->answers, $path, $current);
    }

    /** Saves the answers so far, to finish later. */
    public function saveDraft(): void
    {
        $user = auth()->user();
        if (! $user || ! FormEngine::setting($this->form(), 'drafts')) {
            $this->addError('form', 'Please sign in to save and finish later.');

            return;
        }
        $this->writeDraft($user);
        $this->dispatch('form-saved');
    }

    private function autosave(): void
    {
        if (($user = auth()->user()) && FormEngine::setting($this->form(), 'drafts')) {
            $this->writeDraft($user);
        }
    }

    private function writeDraft(User $user): void
    {
        $draft = FormDraft::updateOrCreate(
            ['form_definition_id' => $this->formId, 'user_id' => $user->id],
            ['data' => $this->answers, 'files' => $this->files, 'step' => $this->step],
        );
        $this->savedAt = $draft->updated_at->format('j M Y, H:i');
    }

    public function submit(): mixed
    {
        $form = $this->form();
        if ($refusal = app(ProgrammeSessions::class)->formRefusal($form, auth()->user())) {
            $this->refusal = $refusal;

            return null;
        }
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
        $files = Arr::only($this->files, FormEngine::fileIds($form, $data));
        $submission = $form->submissions()->create([
            'user_id' => $user?->exists ? $user->id : null, 'data' => $data, 'files' => $files ?: null,
            'ip' => request()->ip(), 'user_agent' => substr((string) request()->userAgent(), 0, 250),
        ]);
        if ($user?->exists) {
            FormEngine::saveToAccount($form, $data, $user);
            FormDraft::where('form_definition_id', $form->id)->where('user_id', $user->id)->delete();
            app(CandidacyService::class)->received($submission);
        }
        app(ProgrammeSessions::class)->received($submission);
        $to = array_filter($form->notify_emails ?: []);
        if ($to) {
            rescue(fn () => Mail::to($to)->queue(new FormSubmissionMail($submission)), null, false);
        }
        Webhook::dispatchEvent('form.submitted', ['form' => $form->slug, 'data' => $data]);

        return $this->afterSending($form, $data, $user);
    }

    /** The field an answer path such as "qualifications.0.certificate" belongs to. */
    private function itemAt(string $path): ?array
    {
        $parts = explode('.', $path);
        $item = collect(FormEngine::items($this->form()))->firstWhere('name', $parts[0]);
        if ($item && ($item['type'] ?? '') === 'group' && count($parts) === 3) {
            return collect((array) ($item['fields'] ?? []))->firstWhere('name', $parts[2]);
        }

        return count($parts) === 1 ? $item : null;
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
                $label = mb_strtolower($item['label'] ?? $item['name']);
                $labels['answers.'.$item['name']] = $label;
                $labels['answers.'.$item['name'].'.from'] = $label.' (from)';
                $labels['answers.'.$item['name'].'.to'] = $label.' (to)';
                foreach ((array) ($item['fields'] ?? []) as $sub) {
                    $labels['answers.'.$item['name'].'.*.'.($sub['name'] ?? '')] = mb_strtolower($sub['label'] ?? '');
                    $labels['answers.'.$item['name'].'.*.'.($sub['name'] ?? '').'.from'] = mb_strtolower($sub['label'] ?? '').' (from)';
                    $labels['answers.'.$item['name'].'.*.'.($sub['name'] ?? '').'.to'] = mb_strtolower($sub['label'] ?? '').' (to)';
                }
            }
        }
        // the files must be ones this form kept
        foreach ($rules as $k => $r) {
            if (str_ends_with($k, '.*') && in_array('max:64', $r, true)) {
                $rules[$k][] = Rule::in(array_keys($this->files));
            }
        }
        try {
            $messages = ['answers.*.accepted' => 'Please tick this box to go on.'];
            foreach ($step['items'] as $item) {
                if (($item['type'] ?? '') === 'sessions' && ! empty($item['name'])) {
                    $messages['answers.'.$item['name'].'.*.in'] = 'Someone has just taken this session. Please choose another.';
                    $messages['answers.'.$item['name'].'.max'] = 'Please choose no more than :max.';
                }
            }
            $this->validate($rules, $messages, $labels);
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
            if (FormEngine::setting($form, 'account') === 'required' || FormEngine::fileIds($form, $this->answers)) {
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
            // keep what they typed and uploaded, so nothing is lost while they sign in (never the password)
            $keep = $this->answers;
            unset($keep[$passwordItem['name']]);
            session()->put('form-resume.'.$form->id, ['answers' => $keep, 'files' => $this->files, 'step' => $this->step]);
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
            session()->flash('success', $message);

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

    public function makesAccounts(FormDefinition $form): bool
    {
        $fields = collect($form->fields);

        return $fields->contains(fn ($i) => ($i['save_to'] ?? null) === 'email' && ! empty($i['name'])) && $fields->contains(fn ($i) => ($i['type'] ?? null) === 'password' && ! empty($i['name']));
    }

    public function signInUrl(string $route): string
    {
        return route($route, ['redirect' => $this->returnUrl()]);
    }

    private function returnUrl(): string
    {
        return route('forms.show', ['form' => $this->form()->slug] + ($this->for !== '' ? ['for' => $this->for] : []));
    }

    public function render()
    {
        $steps = $this->steps();
        $this->step = min($this->step, count($steps) - 1);

        return view('livewire.form-wizard', ['form' => $this->form(), 'steps' => $steps, 'current' => $steps[$this->step] ?? $steps[0], 'companies' => FormEngine::companies()]);
    }
}
