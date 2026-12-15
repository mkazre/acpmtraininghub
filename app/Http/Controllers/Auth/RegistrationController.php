<?php

namespace App\Http\Controllers\Auth;

use App\Models\Company;
use App\Models\Lead;
use App\Models\User;
use App\Models\Webhook;
use App\Services\CompanyService;
use App\Services\GlueUp\GlueUpSync;
use App\Services\KnownPerson;
use App\Services\MarketingConsent;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * Sign-up for individuals and companies. The email address comes first: if ACPM already knows it,
 * the person gets a link to take over that record instead of creating a second one.
 */
class RegistrationController extends AuthController
{
    public function __construct(private KnownPerson $known, private CompanyService $companies) {}

    public function showRegister(Request $request)
    {
        $this->rememberRedirect($request);

        return view('auth.register', ['type' => $request->query('type') === 'corporate' ? 'corporate' : 'individual']);
    }

    public function check(Request $request)
    {
        $data = $request->validate(['type' => 'required|in:individual,corporate', 'email' => 'required|email:rfc|max:190']);
        $email = strtolower(trim($data['email']));
        $request->session()->put('register', ['type' => $data['type'], 'email' => $email]);

        return redirect()->route($this->known->exists($email) ? 'register.found' : 'register.details');
    }

    public function details(Request $request)
    {
        $started = $request->session()->get('register');

        return $started ? view('auth.register-details', $started) : redirect()->route('register');
    }

    public function found(Request $request)
    {
        $started = $request->session()->get('register');

        return $started ? view('auth.register-found', $started) : redirect()->route('register');
    }

    public function sendLink(Request $request)
    {
        $started = $request->session()->get('register');
        if (! $started) {
            return redirect()->route('register');
        }
        $key = 'claim-link:'.sha1($started['email']);
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return back()->with('warning', 'We have already sent a few links to this address. Please check your inbox and spam folder, or try again in an hour.');
        }
        RateLimiter::hit($key, 3600);
        if ($started['type'] === 'corporate') {
            $request->session()->put('url.intended', route('company.index'));
        }
        if ($this->known->exists($started['email'])) {
            try {
                $this->known->sendClaimLink($started['email']);
            } catch (\Throwable $e) {
                report($e);

                return back()->with('error', 'We could not send the email just now. Please try again in a few minutes.');
            }
        }

        return back()->with('sent', true);
    }

    public function register(Request $request)
    {
        $corporate = $request->input('type') === 'corporate';
        $data = $request->validate([
            'type' => 'required|in:individual,corporate',
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:80',
            'email' => 'required|email:rfc|max:190',
            'phone' => 'nullable|string|max:40',
            'membership_grade' => 'nullable|string|max:80',
            'member_no' => 'nullable|string|max:40',
            'company_id' => 'nullable|integer',
            'company_name' => [$corporate ? 'required' : 'nullable', 'string', 'min:2', 'max:190'],
            'registration_no' => 'nullable|string|max:60',
            'vat_number' => 'nullable|string|max:60',
            'company_phone' => 'nullable|string|max:60',
            'address' => 'nullable|string|max:500',
            'company_choice' => 'nullable|string|max:20',
            'authorised' => $corporate ? 'accepted' : 'nullable',
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
            'terms' => 'accepted',
            'marketing_opt_in' => 'nullable|boolean',
        ], [
            'terms.accepted' => 'Please accept the terms and privacy policy.',
            'authorised.accepted' => 'Please confirm that you may open an account for this company.',
            'company_name.required' => 'Please enter the name of your company.',
        ]);

        $email = strtolower(trim($data['email']));
        if ($this->known->exists($email)) {
            $request->session()->put('register', ['type' => $data['type'], 'email' => $email]);

            return redirect()->route('register.found');
        }

        // A company has to look at the similar names before a second account is opened for it
        $choice = $data['company_choice'] ?? null;
        $similar = $corporate ? Company::similarTo($data['company_name']) : collect();
        $chosen = $choice === 'new' ? null : $similar->firstWhere('id', (int) $choice);
        if ($similar->isNotEmpty() && $choice !== 'new' && ! $chosen) {
            $request->session()->put('register', ['type' => 'corporate', 'email' => $email]);

            return redirect()->route('register.details')->withInput($request->except('password', 'password_confirmation'))
                ->with('similar', $similar->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->all());
        }
        $join = $corporate ? $chosen
            : (! empty($data['company_id']) ? Company::where('is_listed', true)->where('status', 'active')->find($data['company_id']) : null);

        $user = User::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $email,
            'phone' => $data['phone'] ?? null,
            'company' => $join?->name ?? ($data['company_name'] ?? null),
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

        $message = 'Welcome to the ACPM Training Hub, '.$user->first_name.'! Please check your inbox to verify your email address.';
        if ($join) {
            $this->companies->requestToJoin($user, $join);
            $message .= ' Once you have done that, we will ask '.$join->name.' to confirm that you work there.';
        } elseif ($corporate) {
            $this->companies->open($user, [
                'name' => $data['company_name'], 'registration_no' => $data['registration_no'] ?? null, 'vat_number' => $data['vat_number'] ?? null,
                'phone' => $data['company_phone'] ?? null, 'address' => $data['address'] ?? null,
            ]);
        }

        $request->session()->forget('register');
        $this->signIn($request, $user);

        return redirect()->intended($corporate ? route('company.index') : route('my-learning'))->with('success', $message);
    }

    public function showClaim(string $token)
    {
        $email = $this->known->emailFrom($token);

        return response()->view('auth.register-claim', $email ? ['token' => $token] + $this->known->details($email) : ['token' => null], $email ? 200 : 410)
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function claim(Request $request, string $token)
    {
        $email = $this->known->emailFrom($token);
        if (! $email) {
            return redirect()->route('register')->with('warning', 'That link has expired or was already used. Enter your email address to get a new one.');
        }
        $data = $request->validate([
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:80',
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
            'terms' => 'accepted',
            'marketing_opt_in' => 'nullable|boolean',
        ], ['terms.accepted' => 'Please accept the terms and privacy policy.']);

        $user = User::firstOrNew(['email' => $email]);
        $new = ! $user->exists;
        // Opening the link proves the address. Anyone signed in before, perhaps without that proof, is signed out.
        $user->forceFill([
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'password' => Hash::make($data['password']),
            'email_verified_at' => $user->email_verified_at ?? now(), 'remember_token' => Str::random(60), 'active_session_id' => null,
        ])->save();
        if ($new) {
            $user->assignRole('learner');
            Webhook::dispatchEvent('user.registered', ['email' => $user->email, 'name' => $user->name]);
        }

        $wasAgreed = $user->marketing_opt_in || Lead::where('email', $email)->where('consent', 'yes')->exists();
        if ($request->boolean('marketing_opt_in') || $wasAgreed) {
            app(MarketingConsent::class)->set($email, $request->boolean('marketing_opt_in'), 'Account sign-up');
        }
        Lead::where('email', $email)->update(['user_id' => $user->id]);
        if (setting('glueup_sync_members', false)) {
            rescue(fn () => app(GlueUpSync::class)->link($user));
        }
        $this->companies->linkUser($user, true);

        $request->session()->forget('register');
        $this->signIn($request, $user->refresh());

        return redirect()->intended(Company::managedBy($user)->exists() ? route('company.index') : route('my-learning'))
            ->with('success', 'Welcome, '.$user->first_name.'! Your details are confirmed and you are logged in.');
    }

    /** Names of similar companies for the sign-up form. Names only: no people, addresses or membership details. */
    public function companies(Request $request)
    {
        return response()->json(Company::similarTo(Str::limit((string) $request->query('q'), 100, ''))->map(fn ($c) => ['id' => $c->id, 'name' => $c->name]));
    }

    private function signIn(Request $request, User $user): void
    {
        $guestSession = $request->session()->getId();
        Auth::login($user);
        $request->session()->regenerate();
        $this->afterLogin($request, $user, $guestSession);
    }
}
