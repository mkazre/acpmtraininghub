<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Called by open pages: keeps the session alive and hands out the current security token. */
class SessionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(['token' => csrf_token(), 'user' => $request->user()?->getKey()])
            ->header('Cache-Control', 'no-store, private');
    }
}
