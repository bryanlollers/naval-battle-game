<?php

namespace App\Data;

use App\Enums\SeaDanger;
use InvalidArgumentException;

final readonly class SeaDefinition
{
    private const BATTLE_MASTERY_PER_STAT = [
        'lantern-sea' => 0,
        'trade-wind-sea' => 5,
        'ironwater-sea' => 10,
        'stormglass-sea' => 15,
        'far-horizon-sea' => 20,
    ];

    /**
     * @param  list<SubareaDefinition>  $subareas  Both subareas open together with the sea.
     * @param  ?string  $predecessorId  The sea whose boss gates this one, or null for the starting sea.
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public SeaDanger $danger,
        public int $entryLevel,
        public int $bossLevel,
        public ?string $predecessorId,
        public array $subareas,
    ) {
        if ($subareas === []) {
            throw new InvalidArgumentException('A sea needs at least one subarea.');
        }

        foreach ($subareas as $subarea) {
            if ($subarea->seaId !== $id) {
                throw new InvalidArgumentException("Subarea {$subarea->id} does not belong to sea {$id}.");
            }
        }

        if ($subareas[0]->minLevel !== $entryLevel || end($subareas)->maxLevel !== $bossLevel) {
            throw new InvalidArgumentException("Subareas of sea {$id} must span its level range.");
        }
    }

    public function battleEnemyMastery(): MasteryAllocations
    {
        $points = self::BATTLE_MASTERY_PER_STAT[$this->id];

        return new MasteryAllocations(array_fill_keys(array_keys(MasteryAllocations::BONUS_PER_POINT), $points));
    }

    /** Highest level reachable in this sea; the boss appears here. */
    public function maxLevel(): int
    {
        return $this->bossLevel;
    }
}
