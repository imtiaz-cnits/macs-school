<?php

use App\Http\Controllers\Api\WebsiteContentApiController;
use Illuminate\Support\Facades\Route;

Route::get('/notices', [WebsiteContentApiController::class, 'notices'])
    ->name('api.website.notices');

Route::get('/events', [WebsiteContentApiController::class, 'events'])
    ->name('api.website.events');

Route::get('/media', [WebsiteContentApiController::class, 'mediaByQuery'])
    ->name('api.website.media.query');

Route::get('/media/{bucket}/{path}', [WebsiteContentApiController::class, 'media'])
    ->where('path', '.*')
    ->name('api.website.media');
