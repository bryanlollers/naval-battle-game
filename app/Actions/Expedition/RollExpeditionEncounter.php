<?php

namespace App\Actions\Expedition;

use App\Actions\RollEnemyFleet;
use App\Actions\RollEnemyShip;
use App\Catalogs\ChallengeCatalog;
use App\Catalogs\ExpeditionCatalog;
use App\Catalogs\WeaponCatalog;
use App\Catalogs\WorldCatalog;
use App\Data\EnemyShip;
use App\Data\MissionDefinition;
use App\Enums\ExpeditionNodeType;
use App\Enums\MissionType;
use App\Enums\ShipFaction;
use App\Models\Expedition;
use App\Models\ExpeditionNode;
use LogicException;
use Random\Engine\Mt19937;
use Random\Randomizer;

final readonly class RollExpeditionEncounter
{
    public function __construct(
        private ExpeditionCatalog $catalog,
        private ChallengeCatalog $challenges,
        private WorldCatalog $world,
        private WeaponCatalog $weapons,
    ) {}

    public function execute(Expedition $expedition, ExpeditionNode $node): array
    {
        $random = self::randomFor($expedition, $node, 'encounter');

        $contents = match ($node->type) {
            ExpeditionNodeType::Boss => ['bossId' => $this->catalog->bossId($node->act)],
            ExpeditionNodeType::Elite => ['captainId' => $this->eliteCaptain($expedition->faction, $node->act, $random)],
            default => ['ships' => $this->rollShips($expedition->faction, $node, $random)],
        };

        return [
            ...$contents,
            'specialization' => $this->specialization($node, $contents['bossId'] ?? null, self::randomFor($expedition, $node, 'specialization')),
            'modifiers' => $this->modifiers($node->act, self::randomFor($expedition, $node, 'modifiers')),
        ];
    }

    private function specialization(ExpeditionNode $node, ?string $bossId, Randomizer $random): ?string
    {
        $chance = $this->catalog->specializationChance($node->type, $node->act);
        if ($chance === 0 || $random->getInt(1, 100) > $chance) {
            return null;
        }

        if ($bossId !== null) {
            return ExpeditionCatalog::BOSS_SPECIALIZATIONS[$bossId];
        }

        $pool = array_keys(ExpeditionCatalog::SPECIALIZATIONS);

        return $pool[$random->getInt(0, count($pool) - 1)];
    }

    private function modifiers(int $act, Randomizer $random): array
    {
        $count = $this->catalog->fleetModifierCount($act);

        return $count === 0 ? [] : array_slice($random->shuffleArray(array_keys(ExpeditionCatalog::FLEET_MODIFIERS)), 0, $count);
    }

    public static function randomFor(Expedition $expedition, ExpeditionNode $node, string $purpose): Randomizer
    {
        return new Randomizer(new Mt19937($expedition->seed ^ crc32("{$node->act}:{$node->key}:{$purpose}")));
    }

    private function eliteCaptain(ShipFaction $faction, int $act, Randomizer $random): string
    {
        $rivals = $faction->rivals();
        $roster = $this->challenges->forFaction($rivals[$random->getInt(0, count($rivals) - 1)]);

        return $roster[min($act - 1, count($roster) - 1)]->captainId;
    }

    private function rollShips(ShipFaction $faction, ExpeditionNode $node, Randomizer $random): array
    {
        [$min, $max] = $this->catalog->enemyLevels($node->act, $node->layer);
        $mission = new MissionDefinition(
            id: "expedition-{$node->act}-{$node->key}",
            summary: 'Expedition battle',
            type: MissionType::Battle,
            seaId: $this->world->startingSea()->id,
            subareaId: 'expedition',
            tier: $node->act === 1 && $node->layer === 0 ? RollEnemyShip::UNARMED_MAX_TIER : RollEnemyShip::UNARMED_MAX_TIER + 1,
            minEnemyLevel: $min,
            maxEnemyLevel: $max,
            enemyShipWeights: ExpeditionCatalog::ENEMY_SHIP_WEIGHTS,
            enemyFleetSizeWeights: ExpeditionCatalog::ENEMY_FLEET_SIZE_WEIGHTS_BY_LAYER[$node->layer],
        );

        $ships = (new RollEnemyFleet($random, new RollEnemyShip(randomizer: $random, world: $this->world)))->execute($mission, $faction);

        return array_map(fn (EnemyShip $ship) => [
            'designId' => $ship->designId,
            'level' => $ship->level,
            'upgrades' => get_object_vars($this->catalog->enemyUpgrades($node->act)),
            'weaponDesignId' => $this->scheduledWeaponId($ship->weaponDesignId, $node->act),
            'weaponEnhancement' => $this->catalog->enemyEnhancement($node->act),
        ], $ships);
    }

    private function scheduledWeaponId(string $designId, int $act): string
    {
        $type = ($this->weapons->find($designId) ?? throw new LogicException('Unknown expedition enemy weapon.'))->type;

        return $this->weapons->design($type, $this->catalog->enemyWeaponRarity($act))->id;
    }
}
