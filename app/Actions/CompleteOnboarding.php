<?php

namespace App\Actions;

use App\Catalogs\ShipCatalog;
use App\Enums\ShipFaction;
use App\Enums\WeaponRarity;
use App\Models\Player;
use App\Models\SkillLoadout;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final readonly class CompleteOnboarding
{
    public function __construct(private ShipCatalog $ships) {}

    public function execute(User $user, string $name, ShipFaction $faction): Player
    {
        $nameKey = strtolower($name);

        try {
            return DB::transaction(function () use ($user, $name, $nameKey, $faction): Player {
                $account = User::query()->lockForUpdate()->findOrFail($user->id);
                $existing = $account->player()->first();

                if ($existing !== null) {
                    return $existing;
                }

                $design = $this->ships->find($faction->value.'-sloop')
                    ?? throw new LogicException('The starter ship design is unavailable.');

                $player = $account->player()->create([
                    'name' => $name,
                    'name_key' => $nameKey,
                    'faction' => $faction,
                    'level' => 1,
                    'gold' => 0,
                ]);
                $weapon = $player->weapons()->create([
                    'design_id' => 'standard-cannon',
                    'rarity' => WeaponRarity::Common,
                    'enhancement' => 0,
                ]);
                $ship = $player->ships()->create([
                    'design_id' => $design->id,
                    'name' => $design->name,
                    'owned_weapon_id' => $weapon->id,
                    'completes_at' => now(),
                ]);
                $player->fleets()->create(['name' => 'Fleet 1'])
                    ->slots()->create(['owned_ship_id' => $ship->id, 'position' => 1]);

                // Players start with no learned skills and empty loadout presets.
                for ($position = 1; $position <= SkillLoadout::COUNT; $position++) {
                    $player->skillLoadouts()->create(['position' => $position, 'name' => "Loadout {$position}", 'skill_ids' => []]);
                }

                return $player;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $user->player()->first();
            if ($existing !== null) {
                return $existing;
            }

            if (Player::query()->where('name_key', $nameKey)->exists()) {
                throw ValidationException::withMessages(['name' => 'That player name is already taken.']);
            }

            throw $exception;
        }
    }
}
