<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Commerce\CartService;
use App\Services\CompanyService;
use App\Services\GlueUp\GlueUpSync;
use App\Support\WordPressPassword;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\PasswordReset;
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
            event(new Failed('web', $user, ['email' => $data['email']])); // counted in App\Support\AlertHooks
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
            rescue(fn () => app(GlueUpSync::class)->link($user));
        }
        rescue(fn () => app(CompanyService::class)->linkUser($user));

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
        rescue(fn () => app(CartService::class)->mergeGuestCart($guestSession, $user->id), null, false);
    }
}
