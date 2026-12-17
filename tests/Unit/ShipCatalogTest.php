<?php

namespace Tests\Unit;

use App\Catalogs\ShipCatalog;
use App\Data\ShipDesign;
use App\Enums\ShipFaction;
use App\Enums\ShipType;
use PHPUnit\Framework\TestCase;

class ShipCatalogTest extends TestCase
{
    public function test_it_lists_one_design_per_type_and_faction_in_catalog_order(): void
    {
        $designs = (new ShipCatalog)->all();

        $expected = [];
        foreach (ShipType::cases() as $type) {
            foreach (ShipFaction::cases() as $faction) {
                $expected[] = $faction->value.'-'.$type->value;
            }
        }

        $this->assertCount(28, $designs);
        $this->assertSame($expected, array_map(static fn (ShipDesign $design): string => $design->id, $designs));
        $this->assertSame('Armada Sloop', (new ShipCatalog)->find('royal-lion-armada-sloop')->name);

        foreach ($designs as $design) {
            $this->assertSame($design->faction->value.'-'.$design->type->value, $design->id);
            $this->assertNotSame('', $design->visualDescription);
        }
    }

    public function test_it_finds_a_design_by_id_and_returns_null_for_unknown_ids(): void
    {
        $catalog = new ShipCatalog;
        $design = $catalog->find('dreadtide-legion-frigate');

        $this->assertInstanceOf(ShipDesign::class, $design);
        $this->assertSame('Dreadtide Frigate', $design->name);
        $this->assertSame(ShipType::Frigate, $design->type);
        $this->assertSame(ShipFaction::DreadtideLegion, $design->faction);
        $this->assertNull($catalog->find('unknown-ship'));
    }

    public function test_each_ship_type_has_a_shared_base_profile_across_factions(): void
    {
        $expectedProfiles = [
            'sloop' => ['Evasive skirmisher', 85, 25, 10, 90, 40, 120, 15, 150, 5],
            'brig' => ['Precision attacker', 115, 35, 20, 95, 30, 100, 25, 175, 10],
            'frigate' => ['Balanced heavy warship', 155, 45, 35, 85, 15, 80, 15, 150, 15],
            'galleon' => ['Heavy assault ship', 200, 55, 50, 85, 5, 60, 10, 200, 20],
        ];

        foreach ((new ShipCatalog)->all() as $design) {
            $stats = $design->baseStats;

            $this->assertSame($expectedProfiles[$design->type->value], [
                $design->role,
                $stats->hullPoints,
                $stats->attack,
                $stats->defense,
                $stats->accuracy,
                $stats->evasion,
                $stats->speed,
                $stats->criticalChance,
                $stats->criticalDamage,
                $stats->criticalResistance,
            ], $design->id);
        }
    }
}
