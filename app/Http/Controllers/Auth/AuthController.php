<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Webhook;
use App\Support\WordPressPassword;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        $this->rememberRedirect($request);

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $user = User::where('email', strtolower(trim($data['email'])))->first();

        $ok = false;
        if ($user) {
            if (WordPressPassword::isWordPressHash($user->getAuthPassword())) {
                // Migrated member: verify the WordPress hash once, then upgrade to bcrypt
                if (WordPressPassword::check($data['password'], $user->getAuthPassword())) {
                    $user->forceFill(['password' => Hash::make($data['password'])])->save();
                    $ok = true;
                }
            } else {
                $ok = Hash::check($data['password'], $user->getAuthPassword());
            }
        }

        if (! $ok) {
            throw ValidationException::withMessages(['email' => 'Those details do not match our records.']);
        }

        $guestSession = $request->session()->getId();
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $this->afterLogin($request, $user, $guestSession);

        if ($user->hasAnyRole(['admin', 'editor', 'facilitator']) && ! session()->has('url.intended')) {
            return redirect('/admin');
        }

        return redirect()->intended(route('my-learning'));
    }

    public function showRegister(Request $request)
    {
        $this->rememberRedirect($request);

        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:80',
            'email' => 'required|email:rfc|max:190|unique:users,email',
            'phone' => 'nullable|string|max:40',
            'membership_grade' => 'nullable|string|max:80',
            'member_no' => 'nullable|string|max:40',
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
            'terms' => 'accepted',
            'marketing_opt_in' => 'nullable|boolean',
        ], ['terms.accepted' => 'Please accept the terms and privacy policy.']);

        $user = User::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'name' => $data['first_name'].' '.$data['last_name'],
            'email' => strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'membership_grade' => $data['membership_grade'] ?? null,
            'member_no' => $data['member_no'] ?? null,
            // Once Glue Up confirms memberships, typing a member number is no longer enough for member prices
            'is_member' => ! empty($data['member_no']) && ! setting('glueup_sync_members', false),
            'password' => Hash::make($data['password']),
            'marketing_opt_in' => (bool) ($data['marketing_opt_in'] ?? false),
        ]);
        $user->assignRole('learner');
        event(new Registered($user));
        Webhook::dispatchEvent('user.registered', ['email' => $user->email, 'name' => $user->name]);

        $guestSession = $request->session()->getId();
        Auth::login($user);
        $request->session()->regenerate();
        $this->afterLogin($request, $user, $guestSession);

        return redirect()->intended(route('my-learning'))->with('success', 'Welcome to the ACPM Training Hub, '.$user->first_name.'! Please check your inbox to verify your email address.');
    }

    public function logout(Request $request)
    {
        $request->user()?->forceFill(['active_session_id' => null])->saveQuietly();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function showForgot()
    {
        return view('auth.forgot-password');
    }

    public function sendReset(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        Password::sendResetLink($request->only('email'));

        // Same response whether or not the account exists (no user enumeration)
        return back()->with('status', 'If an account exists for that address, we have emailed a password reset link.');
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Your password has been reset. You can now log in.')
            : back()->withErrors(['email' => __($status)]);
    }

    public function verifyNotice(Request $request)
    {
        return $request->user()->hasVerifiedEmail() ? redirect()->route('my-learning') : view('auth.verify-email');
    }

    public function verify(Request $request, string $id, string $hash)
    {
        $user = $request->user();
        abort_unless((string) $user->getKey() === $id && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }
        if (setting('glueup_sync_members', false)) {
            rescue(fn () => app(\App\Services\GlueUp\GlueUpSync::class)->link($user));
        }

        return redirect()->route('my-learning')->with('success', 'Thank you, your email address is verified.');
    }

    public function resendVerification(Request $request)
    {
        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'A new verification link has been sent to your email address.');
    }

    protected function rememberRedirect(Request $request): void
    {
        if (($to = $request->query('redirect')) && str_starts_with($to, url('/'))) {
            session()->put('url.intended', $to);
        }
    }

    protected function afterLogin(Request $request, User $user, string $guestSession): void
    {
        $user->forceFill(['active_session_id' => $request->session()->getId(), 'last_login_at' => now()])->saveQuietly();
        rescue(fn () => app(\App\Services\Commerce\CartService::class)->mergeGuestCart($guestSession, $user->id), null, false);
    }
}
