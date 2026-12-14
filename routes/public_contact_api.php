<?php

use App\Http\Controllers\Api\PublicContactApiController;
use Illuminate\Support\Facades\Route;

Route::post('/submit', [PublicContactApiController::class, 'submit'])
    ->middleware('throttle:website-public-contact-submit')
    ->name('api.website.contact.submit');
