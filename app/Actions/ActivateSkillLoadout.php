<?php

namespace App\Actions;

use App\Models\Player;

/** Makes one of the player's loadout presets the one used in battle. */
final readonly class ActivateSkillLoadout
{
    public function execute(Player $player, int $position): void
    {
        $player->skillLoadouts()->where('position', $position)->firstOrFail();
        $player->update(['active_skill_loadout' => $position]);
    }
}
