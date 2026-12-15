<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\AuthController;
use App\Models\GlueUpEvent;
use App\Models\User;
use App\Services\GlueUp\GlueUpClient;
use App\Services\GlueUp\GlueUpException;
use App\Services\GlueUp\GlueUpSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Glue Up events, membership renewal and "Log in with Glue Up". */
class GlueUpController extends AuthController
{
    public function __construct(private GlueUpClient $client) {}

    public function events()
    {
        abort_unless(setting('glueup_sync_events', false), 404);

        return view('events.index', ['events' => GlueUpEvent::upcoming()->get()]);
    }

    /** Opens an event's registration page on Glue Up, signed in where possible. */
    public function registerForEvent(Request $request, GlueUpEvent $event)
    {
        abort_unless(setting('glueup_sync_events', false) && $event->is_active, 404);

        return $this->open($request, $event->portal_path);
    }

    /** Opens the membership page on Glue Up, where renewals are paid. */
    public function renew(Request $request)
    {
        $organization = (string) setting('glueup_organization_id', '');

        return $this->token($request) && $organization !== ''
            ? $this->open($request, '/organization/'.$organization.'/memberships/')
            : redirect()->away((string) config('services.glueup.renewal_url'));
    }

    public function showSignIn()
    {
        abort_unless($this->signInEnabled(), 404);

        return view('auth.glueup');
    }

    public function signIn(Request $request)
    {
        abort_unless($this->signInEnabled(), 404);
        $data = $request->validate(['email' => 'required|email|max:190', 'password' => 'required|string|max:200']);

        try {
            $token = $this->client->login(strtolower(trim($data['email'])), $data['password']);
            $person = $this->client->person($token);
        } catch (GlueUpException $e) {
            throw ValidationException::withMessages(['email' => $e->getCode() >= 400 && $e->getCode() < 500
                ? 'Glue Up did not recognise those details.'
                : 'Glue Up is not available right now. Please try again later or log in with your Training Hub password.']);
        }

        // The address is what connects the two accounts, so Glue Up must have confirmed who owns it
        if (! $person['verified'] || ! filter_var($person['email'], FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Please verify your email address in Glue Up first, then try again.']);
        }

        $user = User::where('email', $person['email'])->first();
        if ($user?->hasAnyRole(['admin', 'editor', 'facilitator', 'group_leader'])) {
            throw ValidationException::withMessages(['email' => 'Staff accounts must log in with their Training Hub password.']);
        }
        if (! $user) {
            $user = User::create([
                'first_name' => $person['first_name'] ?: Str::before($person['email'], '@'),
                'last_name' => $person['last_name'],
                'email' => $person['email'],
                'password' => Hash::make(Str::random(40)),
                'email_verified_at' => now(),
            ]);
            $user->assignRole('learner');
        } elseif (! $user->hasVerifiedEmail()) {
            // Someone registered this address without proving it was theirs: their password stops working
            $user->forceFill(['email_verified_at' => now(), 'password' => Hash::make(Str::random(40)), 'remember_token' => Str::random(60)])->save();
        }
        app(GlueUpSync::class)->link($user);
        rescue(fn () => app(\App\Services\CompanyService::class)->linkUser($user, true));

        $guestSession = $request->session()->getId();
        Auth::login($user);
        $request->session()->regenerate();
        $this->afterLogin($request, $user, $guestSession);
        $request->session()->put('glueup', ['user' => $user->id, 'token' => Crypt::encryptString($token)]);

        return redirect()->intended(route('my-learning'));
    }

    private function signInEnabled(): bool
    {
        return setting('glueup_sign_in', false) && $this->client->configured();
    }

    private function token(Request $request): ?string
    {
        $saved = $request->session()->get('glueup');

        return $saved && $saved['user'] === $request->user()?->id ? rescue(fn () => Crypt::decryptString($saved['token']), null, false) : null;
    }

    private function open(Request $request, string $path)
    {
        $link = null;
        if ($token = $this->token($request)) {
            try {
                $link = $this->client->signedInLink($token, $path);
            } catch (GlueUpException) {
                $request->session()->forget('glueup'); // expired: Glue Up asks them to sign in itself
            }
        }

        return redirect()->away($link ?: rtrim((string) config('services.glueup.portal_url'), '/').$path);
    }
}
