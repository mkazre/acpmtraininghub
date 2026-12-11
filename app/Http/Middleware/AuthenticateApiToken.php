<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer-token auth for the REST API. Tokens are issued in Admin → System → API tokens
 * and stored as SHA-256 hashes. Usage: ->middleware('api.token:read') or 'api.token:write'.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, string $ability = 'read'): Response
    {
        $token = ApiToken::findValid($request->bearerToken());

        if (! $token) {
            return response()->json(['message' => 'Missing, invalid or expired API token.'], 401);
        }
        if (! in_array($ability, (array) $token->abilities, true)) {
            return response()->json(['message' => "This token does not have the '$ability' ability."], 403);
        }

        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
