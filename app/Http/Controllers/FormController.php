<?php

namespace App\Http\Controllers;

use App\Mail\FormSubmissionMail;
use App\Models\FormDefinition;
use App\Models\Webhook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class FormController extends Controller
{
    /** A form on its own page, step by step. ?for= names the programme the learner goes on to afterwards. */
    public function show(Request $request, FormDefinition $form)
    {
        abort_unless($form->is_active, 404);
        $for = (string) $request->query('for', '');

        return view('forms.show', ['form' => $form, 'for' => preg_match('/^[a-z0-9-]{1,190}$/', $for) ? $for : '']);
    }

    public function submit(Request $request, FormDefinition $form)
    {
        abort_unless($form->is_active, 404);

        // Honeypot: silently accept bots
        if ($request->filled('_website')) {
            return back()->with('form_success_'.$form->id, $form->success_message ?? 'Thank you, your message has been sent.');
        }

        $rules = [];
        $labels = [];
        foreach ($form->fields as $f) {
            if (($f['type'] ?? '') === 'heading') {
                continue;
            }
            $r = [! empty($f['required']) ? 'required' : 'nullable'];
            $r[] = match ($f['type']) {
                'email' => 'email:rfc',
                'number' => 'numeric',
                'date' => 'date',
                'url' => 'url',
                'checkbox' => 'boolean',
                default => 'string',
            };
            if (in_array($f['type'], ['text', 'tel', 'select', 'radio'])) {
                $r[] = 'max:500';
            }
            if ($f['type'] === 'textarea') {
                $r[] = 'max:10000';
            }
            $rules[$f['name']] = $r;
            $labels[$f['name']] = strtolower($f['label']);
        }

        $data = $request->validate($rules, [], $labels);

        $submission = $form->submissions()->create([
            'user_id' => $request->user()?->id,
            'data' => $data,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 250),
        ]);

        // Everybody on the list under System, Notifications is told by App\Support\AlertHooks
        $to = array_filter($form->notify_emails ?: []);
        if ($to) {
            rescue(fn () => Mail::to($to)->queue(new FormSubmissionMail($submission)), null, false);
        }
        Webhook::dispatchEvent('form.submitted', ['form' => $form->slug, 'data' => $data]);

        return back()->with('form_success_'.$form->id, $form->success_message ?: 'Thank you, your message has been sent. We will be in touch shortly.');
    }
}
