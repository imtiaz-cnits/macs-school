<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ClassesController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Isolated Public Website Server-to-Server API (`/api/v1/website/*`)
Route::prefix('v1/website')
    ->middleware(['website.api', 'throttle:website-api-read'])
    ->group(base_path('routes/website_api.php'));

// Isolated Student Portal Server-to-Server API (`/api/v1/website/student/*`)
// Separate from public `website-api-read` limiter; `website.api` runs BEFORE portal throttles.
Route::prefix('v1/website/student')
    ->middleware(['website.api'])
    ->group(base_path('routes/student_portal_api.php'));


