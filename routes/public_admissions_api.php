<?php

use App\Http\Controllers\Api\PublicAdmissionApiController;
use Illuminate\Support\Facades\Route;

Route::post('/submit', [PublicAdmissionApiController::class, 'submit'])
    ->middleware('throttle:website-public-admission-submit')
    ->name('api.website.admissions.submit');
