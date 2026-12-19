<?php

namespace App\Models;

use App\Catalogs\BossCatalog;
use App\Catalogs\PlayerProgressionCatalog;
use App\Data\BossDefinition;
use App\Data\ChallengeDefinition;
use App\Data\SeaDefinition;
use App\Data\ShipTypeMastery;
use App\Enums\ShipFaction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'name_key', 'faction', 'level', 'experience', 'gold', 'active_skill_loadout', 'mastery_allocations'])]
class Player extends Model
{
    protected $attributes = ['mastery_allocations' => '{}'];

    /** Validation for a player name, shared by onboarding and renaming. */
    public const NAME_RULES = ['required', 'string', 'min:3', 'max:24', 'regex:/\A[A-Za-z0-9][A-Za-z0-9 _-]*[A-Za-z0-9]\z/'];

    public const NAME_MESSAGES = [
        'name.regex' => 'Use letters, digits, spaces, hyphens, or underscores, and start and end with a letter or digit.',
    ];

    /** Trims a submitted name and collapses its runs of spaces; leaves anything else for validation to reject. */
    public static function normalizeName(mixed $name): mixed
    {
        return is_string($name) ? preg_replace('/ +/', ' ', trim($name)) : $name;
    }

    public function ships(): HasMany
    {
        return $this->hasMany(OwnedShip::class);
    }

    public function weapons(): HasMany
    {
        return $this->hasMany(OwnedWeapon::class);
    }

    public function ensureInventoryHasRoom(string $field, string $message): void
    {
        if ($this->weapons()->where('stashed', false)->count() >= OwnedWeapon::INVENTORY_CAPACITY) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    public function fleets(): HasMany
    {
        return $this->hasMany(Fleet::class)->orderBy('id');
    }

    public function skillResearch(): HasMany
    {
        return $this->hasMany(SkillResearch::class);
    }

    public function skillLoadouts(): HasMany
    {
        return $this->hasMany(SkillLoadout::class)->orderBy('position');
    }

    public function salvageDispatches(): HasMany
    {
        return $this->hasMany(SalvageDispatch::class);
    }

    public function battles(): HasMany
    {
        return $this->hasMany(Battle::class);
    }

    public function bossVictories(): HasMany
    {
        return $this->hasMany(BossVictory::class);
    }

    /** Uses the loaded bossVictories relation when present, so a response that checks many gates queries once. */
    public function hasDefeatedBoss(BossDefinition $boss): bool
    {
        if ($this->relationLoaded('bossVictories')) {
            return $this->bossVictories->contains('boss_id', $boss->id);
        }

        return $this->bossVictories()->where('boss_id', $boss->id)->exists();
    }

    public function challengeVictories(): HasMany
    {
        return $this->hasMany(ChallengeVictory::class);
    }

    /** Uses the loaded challengeVictories relation when present, so a roster response queries once. */
    public function hasDefeatedCaptain(string $captainId): bool
    {
        if ($this->relationLoaded('challengeVictories')) {
            return $this->challengeVictories->contains('captain_id', $captainId);
        }

        return $this->challengeVictories()->where('captain_id', $captainId)->exists();
    }

    /** Captains unlock in roster order: the first is always open, each later one after the previous is beaten. */
    public function canChallenge(ChallengeDefinition $challenge): bool
    {
        $previous = $challenge->previousCaptainId();

        return $previous === null || $this->hasDefeatedCaptain($previous);
    }

    public function expeditions(): HasMany
    {
        return $this->hasMany(Expedition::class)->orderBy('id');
    }

    public function activeExpedition(): HasOne
    {
        return $this->hasOne(Expedition::class, 'active_player_id');
    }

    /** The unfinished battle, if any. A player has at most one. */
    public function activeBattle(): HasOne
    {
        return $this->hasOne(Battle::class, 'active_player_id');
    }

    /** Rejects changes that the active battle locks (plan section 12). */
    public function ensureNotInBattle(string $field, string $what): void
    {
        if ($this->activeBattle()->exists()) {
            throw ValidationException::withMessages([$field => "{$what} cannot be changed during a battle."]);
        }
    }

    public function fleetInBattle(int $fleetId): bool
    {
        return $this->activeBattle()->where('fleet_id', $fleetId)->exists();
    }

    /**
     * Rejects changes to an owned ship (upgrades, weapon swaps, weapon enhancement) while it is at sea: in the active
     * battle, or in a fleet away on salvage.
     */
    public function ensureShipCanChange(int $shipId, string $field): void
    {
        if ($this->shipInBattle($shipId)) {
            throw ValidationException::withMessages([$field => 'Ships cannot be changed during their battle.']);
        }

        $salvaging = $this->fleets()
            ->whereHas('slots', fn ($slots) => $slots->where('owned_ship_id', $shipId))
            ->whereHas('salvageDispatch', fn ($dispatches) => $dispatches->where('completes_at', '>', now()))
            ->value('name');

        if ($salvaging !== null) {
            throw ValidationException::withMessages([$field => "Ships cannot be changed while {$salvaging} is away on salvage."]);
        }
    }

    /** Whether the owned ship sails in the active battle. */
    public function shipInBattle(int $shipId): bool
    {
        return $this->battleCombatants()->where('owned_ship_id', $shipId)->exists();
    }

    /**
     * Ids of the owned ships sailing in the active battle.
     *
     * @return list<int>
     */
    public function battleShipIds(): array
    {
        return $this->battleCombatants()->whereNotNull('owned_ship_id')->pluck('owned_ship_id')->all();
    }

    /** @return Builder<BattleCombatant> */
    private function battleCombatants(): Builder
    {
        return BattleCombatant::query()->whereHas('battle', fn ($battles) => $battles->where('active_player_id', $this->id));
    }

    /**
     * Adds experience, levelling up while it covers the next level's requirement. Experience stops accruing at the
     * maximum level. Does not save.
     *
     * @return int Levels gained.
     */
    public function gainExperience(int $xp, PlayerProgressionCatalog $progression): int
    {
        $levels = 0;
        $experience = $this->experience + $xp;

        while (($needed = $progression->xpToNextLevel($this->level)) !== null && $experience >= $needed) {
            $experience -= $needed;
            $this->level++;
            $levels++;
        }

        $this->experience = $progression->xpToNextLevel($this->level) === null ? 0 : $experience;

        return $levels;
    }

    public function masteryEarned(): int
    {
        return ShipTypeMastery::earnedAt($this->level);
    }

    public function mastery(): ShipTypeMastery
    {
        return new ShipTypeMastery($this->mastery_allocations ?? []);
    }

    /** Whether the player may sail this sea: the starting sea always, every other once its predecessor's boss is defeated. */
    public function hasOpenedSea(SeaDefinition $sea): bool
    {
        if ($sea->predecessorId === null) {
            return true;
        }

        $gate = (new BossCatalog)->forSea($sea->predecessorId);

        return $gate !== null && $this->hasDefeatedBoss($gate);
    }

    protected function casts(): array
    {
        return ['faction' => ShipFaction::class, 'level' => 'integer', 'experience' => 'integer', 'gold' => 'integer', 'active_skill_loadout' => 'integer', 'mastery_allocations' => 'array'];
    }
}
