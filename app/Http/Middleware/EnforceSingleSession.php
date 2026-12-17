<?php

namespace App\Http\Middleware;

use App\Models\ContentAccessLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Copy protection / anti account-sharing: a learner can only be signed in on one device at a time.
 * Signing in elsewhere ends the older session. Staff accounts are exempt. Toggle in Settings.
 * Also records last activity and enforces maintenance mode for non-staff.
 */
class EnforceSingleSession
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (setting('maintenance_mode', false) && ! $user?->hasAnyRole(['admin', 'editor'])
            && ! $request->is('login', 'logout', 'admin*', 'livewire*', 'session/refresh', 'verify/*', 'payments/*')) {
            return response()->view('errors.maintenance', [], 503);
        }

        if ($user && setting('single_session', true) && ! $user->hasAnyRole(['admin', 'editor', 'facilitator'])) {
            $sid = $request->session()->getId();
            if ($user->active_session_id && $user->active_session_id !== $sid) {
                ContentAccessLog::record('session_kicked', 'Signed in on another device');
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                $why = 'You were signed out because your account was used to sign in on another device. For security, an account can only be active on one device at a time.';

                return $request->routeIs('session.refresh')
                    ? response()->json(['token' => csrf_token(), 'user' => null, 'message' => $why])
                    : redirect()->route('login')->with('status', $why);
            }
        }

        if ($user && (! $user->last_activity_at || $user->last_activity_at->lt(now()->subMinutes(5)))) {
            $user->forceFill(['last_activity_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
