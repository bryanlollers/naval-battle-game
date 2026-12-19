<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expeditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->foreignId('active_player_id')->nullable()->unique()->constrained('players')->cascadeOnDelete();
            $table->unsignedInteger('seed');
            $table->string('faction', 40);
            $table->unsignedTinyInteger('level')->default(1);
            $table->unsignedSmallInteger('upgrade_points')->default(0);
            $table->unsignedInteger('currency')->default(0);
            $table->unsignedTinyInteger('act')->default(1);
            $table->string('current_node_key', 16)->nullable();
            $table->json('learned_skills');
            $table->json('equipped_skills');
            $table->json('mastery_allocations');
            $table->string('status', 16);
            $table->unsignedSmallInteger('battles_won')->default(0);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('expedition_nodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expedition_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('act');
            $table->string('key', 16);
            $table->unsignedTinyInteger('layer');
            $table->unsignedTinyInteger('row');
            $table->string('type', 16);
            $table->json('next_keys');
            $table->string('state', 16);
            $table->json('contents')->nullable();
            $table->json('offer')->nullable();
            $table->unsignedInteger('currency_reward')->default(0);
            $table->unique(['expedition_id', 'act', 'key']);
        });

        Schema::create('expedition_ships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expedition_id')->constrained()->cascadeOnDelete();
            $table->string('design_id', 60);
            $table->string('name', 40);
            $table->unsignedTinyInteger('position')->nullable();
            $table->unsignedInteger('hull');
            $table->boolean('sunk')->default(false);
            $table->unsignedTinyInteger('hull_level')->default(0);
            $table->unsignedTinyInteger('armor_plating')->default(0);
            $table->unsignedTinyInteger('rudder')->default(0);
            $table->unsignedTinyInteger('sails')->default(0);
            $table->unsignedTinyInteger('bulkheads')->default(0);
            $table->string('weapon_design_id', 40);
            $table->unsignedTinyInteger('weapon_enhancement')->default(0);
        });

        Schema::create('expedition_weapons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expedition_id')->constrained()->cascadeOnDelete();
            $table->string('design_id', 40);
            $table->unsignedTinyInteger('enhancement')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expedition_weapons');
        Schema::dropIfExists('expedition_ships');
        Schema::dropIfExists('expedition_nodes');
        Schema::dropIfExists('expeditions');
    }
};
