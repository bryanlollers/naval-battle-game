<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\CombatCatalogController;
use App\Http\Controllers\CombatSimulatorController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'spa')->name('home');
Route::view('/sign-in', 'spa')->name('login');
Route::view('/sign-up', 'spa')->name('register');
Route::view('/onboarding', 'spa')->name('onboarding');
Route::view('/docks', 'spa')->name('docks');
Route::view('/ships', 'spa');
Route::view('/fleet', 'spa');
Route::view('/weapons', 'spa');
Route::view('/shipyard', 'spa');
Route::view('/foundry', 'spa');
Route::view('/quarters', 'spa');
Route::view('/exploration', 'spa');
Route::view('/tavern', 'spa');
Route::view('/challenges', 'spa');
Route::view('/expedition', 'spa');
Route::view('/battle', 'spa');
Route::view('/settings', 'spa');

Route::get('/session', [AccountController::class, 'session']);
Route::post('/sign-in', [AccountController::class, 'login'])->middleware('throttle:10,1');
Route::post('/sign-up', [AccountController::class, 'register'])->middleware('throttle:5,1');
Route::post('/sign-out', [AccountController::class, 'logout'])->middleware('auth:web');

// Development tool, off unless COMBAT_SIMULATOR=true. The catalog stays public: the game's battle page loads it too.
Route::get('/combat', function () {
    abort_unless(config('app.combat_simulator'), 404);

    return view('combat');
});
Route::get('/combat/catalog', CombatCatalogController::class);
Route::post('/combat/preview', [CombatSimulatorController::class, 'preview']);
Route::post('/combat/battle', [CombatSimulatorController::class, 'store']);
Route::get('/combat/battle', [CombatSimulatorController::class, 'show']);
Route::post('/combat/battle/actions', [CombatSimulatorController::class, 'act']);
