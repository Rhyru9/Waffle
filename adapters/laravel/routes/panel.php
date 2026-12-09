<?php

use Illuminate\Support\Facades\Route;
use Waffle\Laravel\Http\Controllers\PanelController;

Route::get('/', [PanelController::class, 'dashboard'])->name('dashboard');
Route::get('/logo.png', [PanelController::class, 'logo'])->name('logo');
Route::get('/logo-light.png', [PanelController::class, 'logoLight'])->name('logo.light');
Route::get('/favicon.png', [PanelController::class, 'favicon'])->name('favicon');
Route::get('/events', [PanelController::class, 'events'])->name('events');
Route::get('/events/{id}', [PanelController::class, 'event'])->whereNumber('id')->name('event');
Route::get('/bans', [PanelController::class, 'bans'])->name('bans');
Route::post('/bans', [PanelController::class, 'ban'])->name('ban');
Route::post('/bans/lift', [PanelController::class, 'unban'])->name('unban');
Route::get('/settings', [PanelController::class, 'settings'])->name('settings');
Route::post('/settings', [PanelController::class, 'saveSettings'])->name('settings.save');
Route::post('/settings/reset', [PanelController::class, 'resetSettings'])->name('settings.reset');
Route::post('/locale', [PanelController::class, 'locale'])->name('locale');
