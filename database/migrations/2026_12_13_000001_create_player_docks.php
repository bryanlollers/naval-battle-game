<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name', 24);
            $table->string('name_key', 24)->unique();
            $table->string('faction', 32);
            $table->unsignedSmallInteger('level');
            // Experience earned toward the next level.
            $table->unsignedInteger('experience')->default(0);
            $table->unsignedBigInteger('gold')->default(0);
            // Position of the skill loadout used in battle.
            $table->unsignedTinyInteger('active_skill_loadout')->default(1);
            $table->json('mastery_allocations');
            $table->unsignedInteger('current_day')->default(1);
            $table->timestamps();
        });

        Schema::create('owned_weapons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            // A WeaponCatalog design id. The design fixes the weapon's type and rarity.
            $table->string('design_id', 40);
            $table->unsignedTinyInteger('enhancement')->default(0);
            $table->boolean('stashed')->default(false);
            $table->timestamps();
        });

        Schema::create('owned_ships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->string('design_id', 40);
            $table->string('name', 40);
            $table->unsignedTinyInteger('hull')->default(0);
            $table->unsignedTinyInteger('armor_plating')->default(0);
            $table->unsignedTinyInteger('rudder')->default(0);
            $table->unsignedTinyInteger('sails')->default(0);
            $table->unsignedTinyInteger('bulkheads')->default(0);
            // Every ship is armed. Nullable only so two ships can swap weapons inside a transaction.
            $table->foreignId('owned_weapon_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('completes_on_day');
            $table->timestamps();
        });

        // Up to Fleet::MAX_PER_PLAYER fleets per player.
        Schema::create('fleets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->string('name', 24);
            $table->timestamps();
        });

        // A ship sails in at most one fleet.
        Schema::create('fleet_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fleet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owned_ship_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->unique(['fleet_id', 'position']);
        });

        // One row per skill the player has researched or is researching; learned once its completion day is reached.
        Schema::create('skill_research', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->string('skill_id', 40);
            $table->unsignedInteger('completes_on_day');
            $table->timestamps();
            $table->unique(['player_id', 'skill_id']);
        });

        Schema::create('skill_loadouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('name', 24);
            // Ordered list of up to three distinct learned skill ids.
            $table->json('skill_ids');
            $table->timestamps();
            $table->unique(['player_id', 'position']);
        });

        Schema::create('salvage_ships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->string('size', 16);
            $table->unsignedInteger('completes_on_day');
            $table->timestamps();
        });

        Schema::create('salvage_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salvage_ship_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('mission_id', 60);
            $table->unsignedTinyInteger('days');
            $table->unsignedBigInteger('gold');
            $table->unsignedInteger('completes_on_day');
            $table->timestamps();
            $table->unique(['player_id', 'mission_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salvage_dispatches');
        Schema::dropIfExists('salvage_ships');
        Schema::dropIfExists('skill_loadouts');
        Schema::dropIfExists('skill_research');
        Schema::dropIfExists('fleet_slots');
        Schema::dropIfExists('fleets');
        Schema::dropIfExists('owned_ships');
        Schema::dropIfExists('owned_weapons');
        Schema::dropIfExists('players');
    }
};
