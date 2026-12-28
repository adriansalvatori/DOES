<?php

/*
|--------------------------------------------------------------------------
| The website's API
|--------------------------------------------------------------------------
|
| Called by kudosprintmedia.com only, server to server. Every request is signed with the shared secret
| (App\Infrastructure\Website\RequestSignature). See docs/website.md.
|
*/

use App\Http\Controllers\Api\WebsiteCatalogueController;
use App\Http\Controllers\Api\WebsiteLeadController;
use App\Http\Middleware\VerifyWebsiteSignature;
use Illuminate\Support\Facades\Route;

Route::prefix('website')->middleware(['throttle:120,1', VerifyWebsiteSignature::class])->group(function (): void {
    Route::post('leads', [WebsiteLeadController::class, 'store'])->name('api.website.leads.store');
    // 01-png, not 01.png: the host's CDN answers every address that ends like a picture by itself, with a 404.
    Route::post('leads/{uuid}/files/{key}', [WebsiteLeadController::class, 'file'])->whereUuid('uuid')->where('key', '\d{2}-(jpg|png|webp|pdf)')->name('api.website.leads.file');
    Route::get('catalogue', WebsiteCatalogueController::class)->name('api.website.catalogue');
});
