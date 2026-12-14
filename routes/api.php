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

// Isolated Public Dynamic Result Search & Official PDF API (`/api/v1/website/results/*`)
// `website.api` runs BEFORE per-client-IP PDF throttles so X-Forwarded-Client-IP is HMAC-verified.
Route::prefix('v1/website/results')
    ->middleware(['website.api'])
    ->group(base_path('routes/public_results_api.php'));

// Isolated Public Online Admission Submission API (`/api/v1/website/admissions/*`)
// `website.api` runs BEFORE per-client-IP anti-spam throttle.
Route::prefix('v1/website/admissions')
    ->middleware(['website.api'])
    ->group(base_path('routes/public_admissions_api.php'));

// Isolated Public Website Contact Inquiry API (`/api/v1/website/contact/*`)
// `website.api` runs BEFORE per-client-IP anti-spam throttle.
Route::prefix('v1/website/contact')
    ->middleware(['website.api'])
    ->group(base_path('routes/public_contact_api.php'));


