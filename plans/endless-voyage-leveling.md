# Keep Endless Voyage fleet levels in step with bosses

The fleet currently gains ten levels per clear even on a route with no elites. Seven stops give one level each, the boss gives two, and entering the next act gives one. Bosses gain six levels per act. By Act 5 the fleet can face a level 34 boss at level 48, triggering both maximum penalties in `LevelGap` against the boss.

## Proposed balance

Keep the Act 1 cap at 10 and raise it by six each act until 50. Use `ExpeditionCatalog::bossLevel($act)` as the fleet cap while the two curves share the same target. Keep all current rewards, including upgrade points for levels blocked by the cap.

The earlier proposal also removed levels from non-combat stops and reduced the boss reward to one. That would leave a route with four ordinary battles and three non-combat stops at level 5 against the first level 10 boss. Routes with fewer battles would fall further behind. Changing only the cap preserves the opening difficulty and isolates the effect of slower growth.

| Act | Current fleet at boss | Proposed fleet at boss | Boss | Proposed next act start |
|---:|---:|---:|---:|---:|
| 1 | 8 | 8 | 10 | 11 |
| 2 | 18 | 16 | 16 | 17 |
| 3 | 28 | 22 | 22 | 23 |
| 4 | 38 | 28 | 28 | 29 |
| 5 | 48 | 34 | 34 | 35 |
| 6 | 50 | 40 | 40 | 41 |
| 7 | 50 | 46 | 46 | 47 |
| 8 | 50 | 50 | 50 | 50 |

Values assume a level 1 start, no elites, and every battle won. Elite victories can bring the fleet to the cap sooner. From Act 2 onward even a route without elites reaches the cap before the boss. Check whether the remaining upgrade points make those stops rewarding enough.

## Implementation order

Begin only after implementation is requested. Read the backend rules first. Run `docker compose exec -T laravel.test php artisan test --filter=ExpeditionTest` after each step.

1. **Capture the progression curve.** Add cases in `tests/Feature/ExpeditionTest.php` for the table above using fixed expected values. Exercise seven stops, boss victory, and reward resolution in order. Confirm the current code first diverges at the Act 2 boss. Include an elite route and a route with several non-combat stops.
2. **Align the cap.** Update `maxLevel()` in `app/Catalogs/ExpeditionCatalog.php` and remove the unused fleet growth constant. Verify caps of 10, 16, 46, 50 and 50 in acts 1, 2, 7, 8 and 9. Confirm enemy levels remain unchanged.
3. **Verify rewards and transitions.** Exercise `Expedition::gainLevels`, `FinalizeExpeditionBattle` and `ResolveExpeditionOffer` through the existing endpoints. At level 15 in Act 2, an elite victory must give level 16 and two points. A subsequent non-combat stop must give one point at level 16. A boss win at cap grants two points, then resolving the offer starts Act 3 at level 17 with one additional point. Repeat at level 50 and verify only points increase. Check that losses award nothing and permanent player XP stays unchanged.
4. **Check combat impact and documentation.** Verify the fleet level in battle snapshots and confirm neither side receives a level-gap penalty at the listed boss encounters. Run `docker compose exec -T laravel.test php artisan test --filter="ExpeditionTest|CombatEngineTest"`. Update the unreleased Endless Voyage cap description in `CHANGELOG.md` once the checks pass.

## Out of scope

- Permanent player progression and ordinary battle rewards use separate progression rules.
- Enemy stats, equipment and upgrade-point payouts stay fixed so the effect of the cap can be measured independently.
- Overall win-rate tuning requires separate combat simulations across fleet builds. The level table alone cannot establish encounter difficulty.
