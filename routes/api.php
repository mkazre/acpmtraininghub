<?php

use App\Http\Controllers\Api\V1Controller;
use Illuminate\Support\Facades\Route;

/*
| REST API v1. Authenticate with "Authorization: Bearer acpm_…" using a token from
| Admin → System → API tokens. Rate limited to 60 requests per minute per IP.
*/

Route::prefix('v1')->middleware('throttle:60,1')->group(function () {
    Route::middleware('api.token:read')->group(function () {
        Route::get('/courses', [V1Controller::class, 'courses']);
        Route::get('/courses/{slug}', [V1Controller::class, 'course']);
        Route::get('/users', [V1Controller::class, 'user']);              // ?email=
        Route::get('/enrolments', [V1Controller::class, 'enrolments']);   // ?email=&course=
        Route::get('/certificates/{number}', [V1Controller::class, 'certificate']);
        Route::get('/cpd', [V1Controller::class, 'cpd']);                 // ?email=&year=
    });

    Route::post('/enrolments', [V1Controller::class, 'enrol'])->middleware('api.token:write');
});
