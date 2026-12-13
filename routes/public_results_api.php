<?php

use App\Http\Controllers\Api\PublicResultApiController;
use Illuminate\Support\Facades\Route;

Route::get('/filters', [PublicResultApiController::class, 'filters'])
    ->middleware('throttle:website-api-read')
    ->name('api.website.results.filters');

Route::post('/report-pdf', [PublicResultApiController::class, 'reportPdf'])
    ->middleware('throttle:website-public-result-pdf')
    ->name('api.website.results.report_pdf');
