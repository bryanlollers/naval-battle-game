<?php

namespace App\Actions;

use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\WorldCatalog;
use App\Data\CaptainSkill;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Starts researching a skill: pays its gold cost and runs for its research days. One research at a time per player. */
final readonly class StartSkillResearch
{
    public function __construct(private CaptainSkillCatalog $skills, private WorldCatalog $world) {}

    /** Whether the player has opened the sea that makes this skill eligible for research. */
    public function isUnlocked(Player $player, CaptainSkill $skill): bool
    {
        if ($skill->seaId === null) {
            return false;
        }

        $sea = $this->world->findSea($skill->seaId)
            ?? throw new LogicException('Unknown skill research sea.');

        return $player->hasOpenedSea($sea);
    }

    public function execute(Player $player, string $skillId): void
    {
        $skill = $this->skills->find($skillId)
            ?? throw ValidationException::withMessages(['skillId' => 'Unknown skill.']);

        if ($skill->isExclusive()) {
            throw ValidationException::withMessages(['skillId' => "{$skill->name} is a faction skill and cannot be researched."]);
        }

        DB::transaction(function () use ($player, $skill): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);

            if (! $this->isUnlocked($lockedPlayer, $skill)) {
                throw ValidationException::withMessages(['skillId' => "{$skill->name} is not available for research yet."]);
            }

            if ($lockedPlayer->skillResearch()->where('skill_id', $skill->id)->exists()) {
                throw ValidationException::withMessages(['skillId' => "{$skill->name} has already been researched."]);
            }

            if ($lockedPlayer->skillResearch()->where('completes_on_day', '>', $lockedPlayer->current_day)->exists()) {
                throw ValidationException::withMessages(['skillId' => 'Another research is in progress.']);
            }

            if ($lockedPlayer->gold < $skill->researchCost) {
                throw ValidationException::withMessages(['skillId' => "Not enough gold to research {$skill->name}."]);
            }

            $lockedPlayer->decrement('gold', $skill->researchCost);
            $lockedPlayer->skillResearch()->create([
                'skill_id' => $skill->id,
                'completes_on_day' => $lockedPlayer->current_day + $skill->researchDays,
            ]);
        }, 3);
    }
}
