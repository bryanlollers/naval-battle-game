<?php

namespace Tests\Unit;

use App\Catalogs\CaptainSkillCatalog;
use App\Data\CaptainSkill;
use App\Enums\SkillCategory;
use App\Enums\SkillTarget;
use App\Enums\WeaponTargeting;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CaptainSkillCatalogTest extends TestCase
{
    public function test_it_lists_the_thirteen_skills_with_their_balance_baseline(): void
    {
        $catalog = new CaptainSkillCatalog;
        $expected = [
            ['full-broadside', SkillTarget::Self, ['damage-dealt' => 75], 2, 0, [], null, null],
            ['deadeye', SkillTarget::Self, ['accuracy' => 20], 2, 0, [], null, null],
            ['evasive-maneuver', SkillTarget::Self, ['evasion' => 15], 2, 0, [], null, null],
            ['armor-piercing', SkillTarget::Self, ['armor-ignored' => 60], 2, 0, [], null, null],
            ['emergency-repairs', SkillTarget::Self, [], 0, 30, [], null, null],
            ['rapid-reload', SkillTarget::Self, ['follow-up-volley' => 60], 1, 0, [], null, null],
            ['expose-weakness', SkillTarget::Enemy, ['damage-taken' => 25], 2, 0, [], null, null],
            ['suppressing-fire', SkillTarget::Enemy, ['accuracy' => -20], 2, 0, [], null, null],
            ['crippling-shot', SkillTarget::Enemy, ['damage-dealt' => -25], 2, 0, [], null, null],
            ['focused-assault', SkillTarget::Self, ['focused-fire' => 100], 1, 0, [], null, WeaponTargeting::RandomTargets],
            ['rally-the-fleet', SkillTarget::Allies, ['damage-dealt' => 15], 2, 0, [], null, null],
            ['defensive-formation', SkillTarget::Allies, ['damage-taken' => -20], 2, 0, [], null, null],
            ['last-stand', SkillTarget::Self, ['damage-dealt' => 50, 'damage-taken' => -25], 2, 0, [], 25, null],
        ];

        $actual = [];
        foreach ($catalog->all() as $skill) {
            $actual[] = [
                $skill->id,
                $skill->target,
                $skill->modifiers,
                $skill->duration,
                $skill->healPercent,
                $skill->attackPercents,
                $skill->maxHullPercent,
                $skill->requiredTargeting,
            ];

            $this->assertSame($skill, $catalog->find($skill->id));
            $this->assertNotSame('', $skill->name);
            $this->assertNotSame('', $skill->description);
            $this->assertSame(CaptainSkillCatalog::RESEARCH[$skill->seaId], [$skill->researchCost, $skill->researchHours]);
        }

        $this->assertSame($expected, $actual);
        $this->assertNull($catalog->find('unknown-skill'));
    }

    public function test_skill_ids_and_names_are_unique(): void
    {
        $skills = (new CaptainSkillCatalog)->all();

        $this->assertCount(13, array_unique(array_map(fn (CaptainSkill $skill) => $skill->id, $skills)));
        $this->assertCount(13, array_unique(array_map(fn (CaptainSkill $skill) => $skill->name, $skills)));
    }

    public function test_every_sea_has_a_research_batch(): void
    {
        $seas = array_unique(array_map(fn (CaptainSkill $skill) => $skill->seaId, (new CaptainSkillCatalog)->all()));

        $this->assertSame(array_keys(CaptainSkillCatalog::RESEARCH), array_values($seas));
    }

    public function test_it_rejects_a_skill_without_effect(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CaptainSkill('idle', 'Idle', 'Does nothing.', SkillCategory::Recovery, SkillTarget::Self, 'lantern-sea', 1, 1);
    }

    public function test_it_rejects_temporary_effects_without_duration(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CaptainSkill('broken', 'Broken', 'No duration.', SkillCategory::OffensiveBuff, SkillTarget::Self, 'lantern-sea', 1, 1, modifiers: ['accuracy' => 10]);
    }

    public function test_it_rejects_unknown_modifiers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CaptainSkill('broken', 'Broken', 'Bad modifier.', SkillCategory::OffensiveBuff, SkillTarget::Self, 'lantern-sea', 1, 1, modifiers: ['luck' => 10], duration: 2);
    }
}
