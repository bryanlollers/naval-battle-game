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
            $table->string('faction', 16);
            $table->unsignedSmallInteger('level');
            $table->unsignedBigInteger('gold')->default(0);
            $table->timestamps();
        });

        Schema::create('owned_weapons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->string('design_id', 40);
            $table->string('rarity', 16);
            $table->unsignedTinyInteger('enhancement')->default(0);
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
            // The ship is under construction until this time.
            $table->timestamp('completes_at');
            $table->timestamps();
        });

        Schema::create('fleet_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owned_ship_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->unique(['player_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_slots');
        Schema::dropIfExists('owned_ships');
        Schema::dropIfExists('owned_weapons');
        Schema::dropIfExists('players');
    }
};
