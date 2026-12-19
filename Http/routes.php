<?php

use Illuminate\Support\Facades\Route;
use LaravelWebApp\Http\Controllers\LaravelWebAppController;

// El cargador histórico de módulos también puede incluir este archivo.
if (app()->routesAreCached() || Route::has('laravelwebapp.manifest')) {
    return;
}

Route::middleware(config('laravelwebapp.middleware', config('laravelwebapp.manifest.middleware', ['web'])))
    ->name('laravelwebapp.')
    ->group(static function (): void {
        Route::get('/manifest.json', [LaravelWebAppController::class, 'manifestJson'])->name('manifest');
        Route::get('/offline', [LaravelWebAppController::class, 'offline']);
    });
