<?php

use App\Http\Controllers\GameController;
use App\Http\Controllers\OnboardingController;
use App\Http\Middleware\RequirePlayer;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/onboarding', [OnboardingController::class, 'store']);

    Route::middleware(RequirePlayer::class)->group(function () {
        Route::get('/game', [GameController::class, 'show']);
        Route::post('/ships', [GameController::class, 'buildShip']);
        Route::post('/ships/{ship}/upgrades', [GameController::class, 'upgradeShip'])->whereNumber('ship');
        Route::patch('/ships/{ship}', [GameController::class, 'rename'])->whereNumber('ship');
        Route::put('/ships/{ship}/weapon', [GameController::class, 'equipWeapon'])->whereNumber('ship');
        Route::post('/weapons', [GameController::class, 'buyWeapon']);
        Route::post('/weapons/{weapon}/enhancements', [GameController::class, 'enhanceWeapon'])->whereNumber('weapon');
        Route::put('/fleet', [GameController::class, 'saveFleet']);
        Route::post('/skills/research', [GameController::class, 'researchSkill']);
        Route::put('/skill-loadouts/active', [GameController::class, 'activateLoadout']);
        Route::put('/skill-loadouts/{position}', [GameController::class, 'saveLoadout'])->whereNumber('position');
    });
});
