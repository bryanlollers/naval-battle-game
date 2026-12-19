<?php

namespace App\Actions\Expedition;

use App\Actions\BeginBattle;
use App\Actions\BuildBossFleet;
use App\Actions\BuildChallengeFleet;
use App\Catalogs\BossCatalog;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\ChallengeCatalog;
use App\Catalogs\ExpeditionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\Combatant;
use App\Combat\Side;
use App\Data\BossCombatant;
use App\Data\BossDefinition;
use App\Data\ChallengeDefinition;
use App\Data\ChallengeShip;
use App\Data\EnemyShip;
use App\Data\ExpeditionBattleContext;
use App\Data\ShipStats;
use App\Data\ShipUpgrades;
use App\Enums\ExpeditionNodeState;
use App\Enums\ExpeditionNodeType;
use App\Models\Battle;
use App\Models\Expedition;
use App\Models\ExpeditionNode;
use App\Models\ExpeditionShip;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final readonly class StartExpeditionBattle
{
    public const MISSION_PREFIX = 'expedition-';

    public function __construct(
        private BeginBattle $beginBattle,
        private ShipCatalog $ships,
        private WeaponCatalog $weapons,
        private CaptainSkillCatalog $skills,
        private BossCatalog $bosses,
        private ExpeditionCatalog $catalog,
        private BuildBossFleet $buildBossFleet,
        private ChallengeCatalog $challenges,
        private BuildChallengeFleet $buildChallengeFleet,
    ) {}

    public function execute(Player $player): Battle
    {
        return DB::transaction(function () use ($player): Battle {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);
            $expedition->ensureNotInBattle($lockedPlayer);

            $node = $expedition->currentNode();

            if ($node === null || $node->state !== ExpeditionNodeState::Active || ! $node->type->isBattle() || $node->battle()->exists()) {
                throw ValidationException::withMessages(['expedition' => 'There is no battle to fight here.']);
            }

            $ships = $expedition->afloat()->values();
            $players = [];
            $shipIds = [];
            $hull = [];
            foreach ($ships as $index => $ship) {
                $combatant = $this->playerCombatant($ship, $index + 1, $expedition);
                $players[] = $combatant;
                $shipIds[$combatant->id] = $ship->id;
                $hull[$combatant->id] = min($ship->hull, $combatant->stats->hullPoints);
            }

            [$enemies, $bossSkills, $enemySkills] = $this->enemies($expedition, $node);
            $enemies = $this->applyFleetBonuses($enemies, $this->catalog->fleetBonuses($node->act, $node->contents['specialization'] ?? null, $node->contents['modifiers'] ?? []));
            $skills = $this->battleSkills($expedition);

            return $this->beginBattle->execute(
                $lockedPlayer,
                null,
                [...$players, ...$enemies],
                $skills,
                $bossSkills,
                self::MISSION_PREFIX.$node->type->value,
                $enemySkills,
                new ExpeditionBattleContext($expedition->id, $node->id, $shipIds, $hull),
            );
        }, 3);
    }

    private function playerCombatant(ExpeditionShip $ship, int $position, Expedition $expedition): Combatant
    {
        return Combatant::fromShip(
            id: "p{$position}",
            side: Side::Player,
            position: $position,
            name: $ship->name,
            design: $ship->design(),
            upgrades: $ship->upgrades(),
            weapon: $this->weapons->find($ship->weapon_design_id) ?? throw new LogicException('Unknown expedition weapon.'),
            enhancement: $ship->weapon_enhancement,
            level: $expedition->level,
            mastery: $expedition->mastery(),
        );
    }

    private function enemies(Expedition $expedition, ExpeditionNode $node): array
    {
        $contents = $node->contents ?? throw new LogicException('Expedition encounter was not rolled.');

        if ($node->type === ExpeditionNodeType::Boss) {
            $boss = $this->bosses->find($contents['bossId']) ?? throw new LogicException('Unknown expedition boss.');
            $levelBonus = $this->catalog->bossLevel($node->act) - $boss->flagship()->level;
            $fleet = $this->buildBossFleet->execute($this->expeditionBoss($boss, $node->act), $expedition->faction, $levelBonus, $this->catalog->enemyUpgrades($node->act));

            return [$fleet, [end($fleet)->id => $boss->skills], $this->catalog->bossSkills($boss->id, $node->act)];
        }

        if ($node->type === ExpeditionNodeType::Elite) {
            $challenge = $this->challenges->find($contents['captainId']) ?? throw new LogicException('Unknown expedition elite.');
            $factionSkill = $this->skills->forFaction($challenge->faction);

            $fleet = array_map(
                fn (Combatant $ship) => new Combatant(...[...get_object_vars($ship), 'level' => min($ship->level, ExpeditionCatalog::ELITE_MAX_LEVEL)]),
                $this->buildChallengeFleet->execute($this->expeditionChallenge($challenge, $node->act), $this->catalog->eliteEscortsRemoved($node->act, $node->layer)),
            );

            return [$fleet, [], $factionSkill === null ? [] : [$factionSkill->id]];
        }

        $fleet = array_map(function (array $ship, int $index): Combatant {
            $design = $this->ships->find($ship['designId']) ?? throw new LogicException('Unknown expedition enemy design.');

            return Combatant::fromShip(
                id: 'e'.($index + 1),
                side: Side::Enemy,
                position: $index + 1,
                name: $design->name,
                design: $design,
                upgrades: new ShipUpgrades(...$ship['upgrades']),
                weapon: $this->weapons->find($ship['weaponDesignId']) ?? throw new LogicException('Unknown expedition enemy weapon.'),
                enhancement: $ship['weaponEnhancement'],
                level: $ship['level'],
            );
        }, $contents['ships'], array_keys($contents['ships']));

        return [$fleet, [], []];
    }

    private function expeditionBoss(BossDefinition $boss, int $act): BossDefinition
    {
        $combatants = array_map(fn (BossCombatant $ship): BossCombatant => new BossCombatant(
            $ship->name,
            $ship->role,
            $ship->shipType,
            $ship->level,
            $this->scheduledWeaponId($ship->weaponDesignId, $act),
            $this->catalog->enemyEnhancement($act),
        ), array_values(array_filter($boss->combatants, fn (BossCombatant $ship) => ! in_array($ship->name, $this->catalog->bossEscortsRemoved($act), true))));

        if ($this->catalog->completedRotations($act) > 0 && count($combatants) < BossDefinition::MAX_SHIPS) {
            $escort = $combatants[0];
            array_unshift($combatants, new BossCombatant("{$escort->name} II", $escort->role, $escort->shipType, $escort->level, $escort->weaponDesignId, $escort->weaponEnhancement));
        }

        return new BossDefinition(...[...get_object_vars($boss), 'combatants' => $combatants]);
    }

    private function expeditionChallenge(ChallengeDefinition $challenge, int $act): ChallengeDefinition
    {
        $ships = array_map(fn (ChallengeShip $ship): ChallengeShip => new ChallengeShip($ship->name, $ship->role, $ship->shipType, new EnemyShip(
            $ship->loadout->designId,
            $ship->loadout->level,
            $this->catalog->enemyUpgrades($act),
            $this->scheduledWeaponId($ship->loadout->weaponDesignId, $act),
            $this->catalog->enemyEnhancement($act),
        )), $challenge->ships);

        return new ChallengeDefinition(...[...get_object_vars($challenge), 'ships' => $ships]);
    }

    private function scheduledWeaponId(string $designId, int $act): string
    {
        $type = ($this->weapons->find($designId) ?? throw new LogicException('Unknown expedition enemy weapon.'))->type;

        return $this->weapons->design($type, $this->catalog->enemyWeaponRarity($act))->id;
    }

    private function applyFleetBonuses(array $enemies, array $bonuses): array
    {
        if (array_sum($bonuses) === 0) {
            return $enemies;
        }

        return array_map(function (Combatant $enemy) use ($bonuses): Combatant {
            $scaled = $enemy->stats->withFlagshipBonus(100 + $bonuses['hullPercent'], 100 + $bonuses['attackPercent'], 100 + $bonuses['defensePercent']);
            $values = get_object_vars($scaled);
            $values['attack'] += $bonuses['attack'];
            $values['defense'] += $bonuses['defense'];
            foreach (array_keys(ExpeditionCatalog::SECONDARY_EARLY_PER_STEP) as $stat) {
                $values[$stat] += $bonuses[$stat];
            }

            return new Combatant(...[...get_object_vars($enemy), 'stats' => Combatant::capped(new ShipStats(...$values))]);
        }, $enemies);
    }

    private function battleSkills(Expedition $expedition): array
    {
        $factionSkill = $this->skills->forFaction($expedition->faction);

        return array_values(array_unique([
            ...($factionSkill === null ? [] : [$factionSkill->id]),
            ...$expedition->equipped_skills,
        ]));
    }
}
