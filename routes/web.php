<?php

use Illuminate\Support\Facades\Route;
use Eii\DocumentVault\Http\Controllers\SharedDocumentController;

Route::middleware(config('document-vault.share_middleware', ['web', 'throttle:30,1']))
    ->prefix(config('document-vault.share_route_prefix', 'vault/share'))
    ->name('document-vault.share.')
    ->group(function () {
        Route::get('/{token}', [SharedDocumentController::class, 'show'])->name('show');
        Route::post('/{token}/unlock', [SharedDocumentController::class, 'unlock'])->name('unlock');
        Route::get('/{token}/download', [SharedDocumentController::class, 'download'])->name('download');
        Route::get('/{token}/preview', [SharedDocumentController::class, 'preview'])->name('preview');
    });
