<?php

namespace App\Actions;

use App\Models\Player;
use App\Models\SkillLoadout;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Renames a skill loadout preset and replaces its skills, which must be learned. */
final readonly class SaveSkillLoadout
{
    /** @param  list<string>  $skillIds  Distinct skill ids, at most SkillLoadout::MAX_SKILLS. */
    public function execute(Player $player, int $position, string $name, array $skillIds): void
    {
        DB::transaction(function () use ($player, $position, $name, $skillIds): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $lockedPlayer->ensureNotInBattle('skillIds', 'Skill loadouts');
            $loadout = $lockedPlayer->skillLoadouts()->where('position', $position)->firstOrFail();
            $learned = $lockedPlayer->skillResearch()->where('completes_at', '<=', now())->pluck('skill_id')->all();

            foreach ($skillIds as $index => $skillId) {
                if (! in_array($skillId, $learned, true)) {
                    throw ValidationException::withMessages(["skillIds.{$index}" => 'Only learned skills can be equipped.']);
                }
            }

            $loadout->update(['name' => $name, 'skill_ids' => array_values($skillIds)]);
        }, 3);
    }
}
