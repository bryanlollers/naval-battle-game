<?php

use App\Http\Controllers\BattleController;
use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\ExplorationController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\SettingsController;
use App\Http\Middleware\RequirePlayer;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/onboarding/factions', [OnboardingController::class, 'factions']);
    Route::post('/onboarding', [OnboardingController::class, 'store']);

    Route::middleware(RequirePlayer::class)->group(function () {
        Route::get('/game', [GameController::class, 'show']);
        Route::get('/settings', [SettingsController::class, 'show']);
        Route::patch('/player', [SettingsController::class, 'renamePlayer']);
        Route::get('/challenges', [ChallengeController::class, 'index']);
        Route::get('/challenges/roster', [ChallengeController::class, 'roster']);
        Route::get('/world', [ExplorationController::class, 'world']);
        Route::get('/exploration', [ExplorationController::class, 'show']);
        Route::post('/salvage', [ExplorationController::class, 'startSalvage']);
        Route::post('/battles', [BattleController::class, 'store']);
        Route::get('/battles/active', [BattleController::class, 'active']);
        Route::get('/battles/{battle}', [BattleController::class, 'show'])->whereNumber('battle');
        Route::post('/battles/{battle}/actions', [BattleController::class, 'act'])->whereNumber('battle');
        Route::post('/ships', [GameController::class, 'buildShip']);
        Route::post('/ships/{ship}/upgrades', [GameController::class, 'upgradeShip'])->whereNumber('ship');
        Route::patch('/ships/{ship}', [GameController::class, 'rename'])->whereNumber('ship');
        Route::put('/ships/{ship}/weapon', [GameController::class, 'equipWeapon'])->whereNumber('ship');
        Route::post('/weapons', [GameController::class, 'buyWeapon']);
        Route::post('/weapons/{weapon}/enhancements', [GameController::class, 'enhanceWeapon'])->whereNumber('weapon');
        Route::post('/weapons/{weapon}/stash', [GameController::class, 'stashWeapon'])->whereNumber('weapon');
        Route::delete('/weapons/{weapon}/stash', [GameController::class, 'unstashWeapon'])->whereNumber('weapon');
        Route::delete('/weapons/{weapon}', [GameController::class, 'sellWeapon'])->whereNumber('weapon');
        Route::post('/fleets', [GameController::class, 'createFleet']);
        Route::put('/fleets/{fleet}', [GameController::class, 'saveFleet'])->whereNumber('fleet');
        Route::delete('/fleets/{fleet}', [GameController::class, 'deleteFleet'])->whereNumber('fleet');
        Route::post('/skills/research', [GameController::class, 'researchSkill']);
        Route::put('/skill-loadouts/active', [GameController::class, 'activateLoadout']);
        Route::put('/skill-loadouts/{position}', [GameController::class, 'saveLoadout'])->whereNumber('position');
    });
});
