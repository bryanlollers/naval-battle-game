<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('battles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            // Set to player_id while the battle is active, null once finalized: at most one active battle per player.
            $table->foreignId('active_player_id')->nullable()->unique()->constrained('players')->cascadeOnDelete();
            $table->foreignId('fleet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('expedition_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('expedition_node_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('mission_id', 60);
            $table->unsignedSmallInteger('rules_version');
            // Bumped on every accepted submission; clients send the version they acted on.
            $table->unsignedInteger('version')->default(1);
            // The full CombatEngine state (BattleState::toArray).
            $table->json('state');
            $table->string('outcome', 16)->nullable();
            // Rewards paid at finalization: only a victory earns them.
            $table->unsignedInteger('xp_reward')->default(0);
            $table->unsignedInteger('gold_reward')->default(0);
            $table->unsignedTinyInteger('levels_gained')->default(0);
            $table->unsignedInteger('repair_cost')->default(0);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // Snapshotted ships, frozen at battle start, with their current hull.
        Schema::create('battle_combatants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battle_id')->constrained()->cascadeOnDelete();
            $table->string('combatant_key', 24);
            $table->string('side', 8);
            $table->unsignedTinyInteger('position');
            $table->foreignId('owned_ship_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('expedition_ship_id')->nullable()->constrained()->nullOnDelete();
            $table->json('snapshot');
            $table->unsignedInteger('hull');
            $table->unique(['battle_id', 'combatant_key']);
        });

        // Accepted player and enemy actions, in order.
        Schema::create('battle_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battle_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('side', 8);
            $table->string('combatant_key', 24)->nullable();
            $table->string('type', 16);
            $table->json('payload');
            // Client-generated id of a player submission; a repeat returns the stored result instead of acting twice.
            $table->string('client_action_id', 64)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['battle_id', 'sequence']);
            $table->unique(['battle_id', 'client_action_id']);
        });

        // Ordered outcomes for presentation and replay.
        Schema::create('battle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('battle_action_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('type', 24);
            $table->json('payload');
            $table->unique(['battle_id', 'sequence']);
        });

        // Each boss a player has defeated, recorded once with the battle that won it. Opens the next sea.
        Schema::create('boss_victories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->string('boss_id', 40);
            $table->foreignId('battle_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['player_id', 'boss_id']);
        });

        // Each Faction Challenge captain a player has beaten, recorded on the first win. Unlocks the next captain.
        Schema::create('challenge_victories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->string('captain_id', 60);
            $table->foreignId('battle_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['player_id', 'captain_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('challenge_victories');
        Schema::dropIfExists('boss_victories');
        Schema::dropIfExists('battle_events');
        Schema::dropIfExists('battle_actions');
        Schema::dropIfExists('battle_combatants');
        Schema::dropIfExists('battles');
    }
};
