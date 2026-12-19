<?php

namespace App\Actions\Expedition;

use App\Catalogs\CaptainSkillCatalog;
use App\Models\Expedition;
use App\Models\Player;
use App\Models\SkillLoadout;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class UpdateExpeditionLoadout
{
    public function __construct(private CaptainSkillCatalog $skills) {}

    public function execute(Player $player, array $formation, array $skillIds): Expedition
    {
        return DB::transaction(function () use ($player, $formation, $skillIds): Expedition {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);
            $expedition->ensureNotInBattle($lockedPlayer);

            $afloat = $expedition->afloat()->pluck('id')->all();
            $sorted = $formation;
            sort($sorted);
            sort($afloat);
            if ($sorted !== $afloat) {
                throw ValidationException::withMessages(['formation' => 'The formation must list every ship afloat once.']);
            }

            if (count($skillIds) > SkillLoadout::MAX_SKILLS || array_diff($skillIds, $expedition->learned_skills) !== []) {
                throw ValidationException::withMessages(['skillIds' => 'Equip up to '.SkillLoadout::MAX_SKILLS.' learned skills.']);
            }

            foreach ($formation as $index => $shipId) {
                $expedition->ships()->whereKey($shipId)->update(['position' => $index + 1]);
            }
            $expedition->update(['equipped_skills' => array_values($skillIds)]);

            return $expedition;
        }, 3);
    }
}
