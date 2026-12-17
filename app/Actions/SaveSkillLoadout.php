<?php

namespace App\Actions;

use App\Catalogs\CaptainSkillCatalog;
use App\Models\Player;
use App\Models\SkillLoadout;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Renames a skill loadout preset and replaces its skills, which must be learned universal skills. Faction skills are never in a preset. */
final readonly class SaveSkillLoadout
{
    public function __construct(private CaptainSkillCatalog $skills) {}

    /** @param  list<string>  $skillIds  Distinct skill ids, at most SkillLoadout::MAX_SKILLS. */
    public function execute(Player $player, int $position, string $name, array $skillIds): void
    {
        DB::transaction(function () use ($player, $position, $name, $skillIds): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $lockedPlayer->ensureNotInBattle('skillIds', 'Skill loadouts');
            $loadout = $lockedPlayer->skillLoadouts()->where('position', $position)->firstOrFail();
            $learned = $lockedPlayer->skillResearch()->where('completes_at', '<=', now())->pluck('skill_id')->all();

            foreach ($skillIds as $index => $skillId) {
                if ($this->skills->find($skillId)?->isExclusive() === true) {
                    throw ValidationException::withMessages(["skillIds.{$index}" => 'Faction skills are always equipped and cannot be added to a loadout.']);
                }

                if (! in_array($skillId, $learned, true)) {
                    throw ValidationException::withMessages(["skillIds.{$index}" => 'Only learned skills can be equipped.']);
                }
            }

            $loadout->update(['name' => $name, 'skill_ids' => array_values($skillIds)]);
        }, 3);
    }
}
