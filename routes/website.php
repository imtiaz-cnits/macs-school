<?php

use App\Http\Controllers\Website\WebAdmissionController;
use App\Http\Controllers\Website\WebContactMessageController;
use App\Http\Controllers\Website\WebEventController;
use App\Http\Controllers\Website\WebNoticeController;
use App\Http\Controllers\Website\WebResultPublishController;
use Illuminate\Support\Facades\Route;

// Website Notices (Isolated `web_notices` CMS)
Route::get('/notices', [WebNoticeController::class, 'index'])
    ->middleware('macs.permission:website.notices.view|website.notices.manage')
    ->name('notices.index');

Route::get('/notices/{webNotice}/attachment', [WebNoticeController::class, 'downloadAttachment'])
    ->whereNumber('webNotice')
    ->middleware('macs.permission:website.notices.view|website.notices.manage')
    ->name('notices.attachment');

Route::middleware('macs.permission:website.notices.manage')->group(function (): void {
    Route::post('/notices', [WebNoticeController::class, 'store'])->name('notices.store');
    Route::put('/notices/{webNotice}', [WebNoticeController::class, 'update'])
        ->whereNumber('webNotice')
        ->name('notices.update');
    Route::patch('/notices/{webNotice}/status', [WebNoticeController::class, 'toggleStatus'])
        ->whereNumber('webNotice')
        ->name('notices.toggle_status');
    Route::delete('/notices/{webNotice}', [WebNoticeController::class, 'destroy'])
        ->whereNumber('webNotice')
        ->name('notices.destroy');
});

// Website News & Events (Isolated `web_events` CMS)
Route::get('/events', [WebEventController::class, 'index'])
    ->middleware('macs.permission:website.events.view|website.events.manage')
    ->name('events.index');

Route::get('/events/{webEvent}/banner', [WebEventController::class, 'previewBanner'])
    ->whereNumber('webEvent')
    ->middleware('macs.permission:website.events.view|website.events.manage')
    ->name('events.banner');

Route::get('/events/{webEvent}/media/{webEventMedia}/{variant?}', [WebEventController::class, 'previewMedia'])
    ->whereNumber(['webEvent', 'webEventMedia'])
    ->whereIn('variant', ['file', 'thumbnail'])
    ->middleware('macs.permission:website.events.view|website.events.manage')
    ->name('events.media');

Route::middleware('macs.permission:website.events.manage')->group(function (): void {
    Route::post('/events', [WebEventController::class, 'store'])->name('events.store');
    Route::put('/events/{webEvent}', [WebEventController::class, 'update'])
        ->whereNumber('webEvent')
        ->name('events.update');
    Route::patch('/events/{webEvent}/status', [WebEventController::class, 'toggleStatus'])
        ->whereNumber('webEvent')
        ->name('events.toggle_status');
    Route::delete('/events/{webEvent}', [WebEventController::class, 'destroy'])
        ->whereNumber('webEvent')
        ->name('events.destroy');
});

// Student Portal Published Results Control (Isolated `web_published_results`)
Route::get('/results', [WebResultPublishController::class, 'index'])
    ->middleware('macs.permission:website.results.view|website.results.manage')
    ->name('results.index');

Route::middleware('macs.permission:website.results.manage')->group(function (): void {
    Route::post('/results/publish', [WebResultPublishController::class, 'publish'])->name('results.publish');
    Route::post('/results/mode', [WebResultPublishController::class, 'updateMode'])->name('results.mode');
    Route::post('/results/unpublish', [WebResultPublishController::class, 'unpublish'])->name('results.unpublish');
    Route::post('/results/bulk-publish', [WebResultPublishController::class, 'bulkPublish'])->name('results.bulk-publish');
});

// Website Online Admission Applications (Isolated `web_admission_applications`)
Route::get('/admissions', [WebAdmissionController::class, 'index'])
    ->middleware('macs.permission:website.admissions.view|website.admissions.manage')
    ->name('admissions.index');

Route::get('/admissions/{webAdmission}/photo', [WebAdmissionController::class, 'previewPhoto'])
    ->whereNumber('webAdmission')
    ->middleware('macs.permission:website.admissions.view|website.admissions.manage')
    ->name('admissions.photo');

Route::get('/admissions/{webAdmission}/document', [WebAdmissionController::class, 'downloadDocument'])
    ->whereNumber('webAdmission')
    ->middleware('macs.permission:website.admissions.view|website.admissions.manage')
    ->name('admissions.document');

Route::middleware('macs.permission:website.admissions.manage')->group(function (): void {
    Route::patch('/admissions/{webAdmission}/status', [WebAdmissionController::class, 'updateStatus'])
        ->whereNumber('webAdmission')
        ->name('admissions.update_status');
    Route::delete('/admissions/{webAdmission}', [WebAdmissionController::class, 'destroy'])
        ->whereNumber('webAdmission')
        ->name('admissions.destroy');
});

// Website Contact Inquiry Inbox (Isolated `web_contact_messages`)
Route::get('/contact-messages', [WebContactMessageController::class, 'index'])
    ->middleware('macs.permission:website.contact.view|website.contact.manage')
    ->name('contact_messages.index');

Route::middleware('macs.permission:website.contact.manage')->group(function (): void {
    Route::patch('/contact-messages/{webContactMessage}/status', [WebContactMessageController::class, 'updateStatus'])
        ->whereNumber('webContactMessage')
        ->name('contact_messages.update_status');
    Route::delete('/contact-messages/{webContactMessage}', [WebContactMessageController::class, 'destroy'])
        ->whereNumber('webContactMessage')
        ->name('contact_messages.destroy');
});

// Manual Public Website Cache Revalidation Trigger
Route::post('/revalidate', [WebNoticeController::class, 'revalidateCache'])
    ->middleware('macs.permission:website.cache.revalidate')
    ->name('revalidate');
