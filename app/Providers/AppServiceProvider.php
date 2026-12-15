<?php

namespace App\Providers;

use App\Combat\CombatEngine;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Built by hand: its optional EnemyAi depends on the engine itself, which autowiring would recurse into.
        $this->app->bind(CombatEngine::class, fn () => new CombatEngine);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
