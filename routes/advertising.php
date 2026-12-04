<?php

use App\Http\Controllers\Advertising\AdvertisingController;
use App\Http\Controllers\Advertising\MetaComposerController;
use Illuminate\Support\Facades\Route;

Route::prefix('gestion-publicitaria')->name('advertising.')->controller(AdvertisingController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('crear', 'create')->name('create');
    Route::get('editar/{id}', 'edit')->name('edit');
    Route::get('detalle/{id}', 'show')->name('show');
    Route::get('bitacora', 'audit')->name('audit');
    Route::get('alertas', 'alerts')->name('alerts');
    Route::get('meta/componer', [MetaComposerController::class, 'show'])->name('meta-compose');
    Route::middleware('throttle:30,1')->group(function (): void {
        Route::post('crear', 'store')->name('store');
        Route::patch('editar/{id}', 'update')->name('update');
        Route::post('activar/{id}', 'activate')->name('activate');
        Route::post('pausar/{id}', 'pause')->name('pause');
        Route::delete('eliminar/{id}', 'remove')->name('remove');
        Route::post('abrir-plataforma', 'external')->name('external');
        Route::patch('alertas/{id}', 'readAlert')->whereUuid('id')->name('alert-read');
        Route::post('meta/revisar', [MetaComposerController::class, 'review'])->name('meta-review');
        Route::post('meta/confirmar', [MetaComposerController::class, 'confirm'])->name('meta-confirm');
    });
});
