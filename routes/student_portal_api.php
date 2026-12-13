<?php

use App\Http\Controllers\Api\StudentPortalApiController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [StudentPortalApiController::class, 'login'])
    ->middleware('throttle:website-student-auth')
    ->name('api.website.student.auth.login');

Route::post('/auth/logout', [StudentPortalApiController::class, 'logout'])
    ->middleware('throttle:website-student-portal-read')
    ->name('api.website.student.auth.logout');

Route::get('/me', [StudentPortalApiController::class, 'me'])
    ->middleware(['throttle:website-student-portal-read', 'website.student'])
    ->name('api.website.student.me');

Route::get('/photo', [StudentPortalApiController::class, 'photo'])
    ->middleware(['throttle:website-student-portal-read', 'website.student'])
    ->name('api.website.student.photo');

Route::get('/attendance', [StudentPortalApiController::class, 'attendance'])
    ->middleware(['throttle:website-student-portal-read', 'website.student'])
    ->name('api.website.student.attendance');

Route::get('/results', [StudentPortalApiController::class, 'results'])
    ->middleware(['throttle:website-student-portal-read', 'website.student'])
    ->name('api.website.student.results');

Route::get('/fees', [StudentPortalApiController::class, 'fees'])
    ->middleware(['throttle:website-student-portal-read', 'website.student'])
    ->name('api.website.student.fees');
