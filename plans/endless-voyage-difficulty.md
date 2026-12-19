# Endless Voyage difficulty implementation plan

## Goal and status

Keep Acts 1–15 stable and make each act from Act 16 onward more challenging. The current rotation bonuses still allow both benchmark builds to win all 300 sampled boss fights at Acts 30, 40 and 50. The proposed schedule gives enemies maximum equipment at Act 16, increases durability and attack every act, and raises six other stats every five acts.

**Pending implementation and simulation.** The results at the end of this plan describe earlier builds. Once implementation is requested, read the [backend rules](../references/backend-rules.md) and capture the current baseline before changing gameplay.

### Existing behavior to preserve

- The [fleet level cap](endless-voyage-leveling.md) follows the boss level up to 50. Levels blocked by the cap still award voyage points. The player limit per stat is 20 through Act 10 and rises by 10 at Acts 11, 21, 31 and every ten acts thereafter.
- Buying hull mastery and a hull upgrade together preserves missing hull. Keep the existing regression test for this transaction.
- Act 2 Windreaver sails without Gale Runner. Returning bosses retain their current formations. The Act 7 difficulty spike remains a separate issue.
- Voyage elites cap at level 50. Ordinary Faction Challenge levels stay unchanged.

## Enemy progression

Apply the schedule to every enemy in regular battles, elite encounters and boss fights, including escorts and flagships. Preserve ship types, weapon types, targeting, formations, faction skills and boss abilities.

| Acts | Equipment | Hull bonus | Ship attack bonus | Other voyage bonuses |
|---|---|---:|---:|---|
| 1–5 | Existing loadouts | 0% | 0% | None |
| 6–10 | Existing loadouts | 10% | 5% | None |
| 11–15 | Existing loadouts | 20% | 10% | None |
| 16 onward | All five parts +10 and legendary weapon +10 | Retain 20% | Retain 10% | Add the increments below |

From Act 16, stop adding the old rotation bonuses. The first increment in **both** schedules applies at Act 16. Percentage points (pp) add directly to the listed percentage stat.

| Stat | Increment | Frequency | Existing stat cap |
|---|---:|---|---:|
| Hull | +2 pp of upgraded hull | Every act | None |
| Ship attack | +2 | Every act | None |
| Defense | +2 | Every act | None |
| Accuracy | +1 pp | Every five acts | 150 |
| Evasion | +1 pp | Every five acts | 50 |
| Critical chance | +1 pp | Every five acts | 50 |
| Critical damage | +1 pp | Every five acts | 250 |
| Critical resistance (resilience) | +1 pp | Every five acts | 30 |
| Speed | +1 | Every five acts | None |

### Calculation order

1. Resolve the encounter and its equipment. Build the upgraded ship stats and apply existing flagship modifiers before voyage scaling.
2. Set `n = max(0, act - 15)` and `steps = intdiv(n + 4, 5)`. The five-act increments land at Acts 16, 21, 26, 31 and so on.
3. For Act 16 onward, multiply hull by `(120 + 2 × n) / 100`. Multiply ship attack by `110 / 100`, then add `2 × n`. Add `2 × n` to defense. Use the existing half-up rounding for percentage calculations. Keep weapon damage separate.
4. Add `steps` to each of the six remaining stats. Apply `Combatant::capped` to the result. Preserve the combat engine’s 10–95% hit chance limits and existing skill calculations.
5. Compute all bonuses once from the encounter’s original stats. Save the final combatants in the battle snapshot so resuming a battle cannot compound bonuses.

### Expected bonuses before stat caps

The percentage column for secondary stats applies separately to accuracy, evasion, critical chance, critical damage and critical resistance.

| Act | Hull | Ship attack | Defense | Each secondary percentage stat | Speed |
|---:|---:|---:|---:|---:|---:|
| 15 | +20% | +10% | +0 | +0 pp | +0 |
| 16 | +22% | +10% + 2 | +2 | +1 pp | +1 |
| 20 | +30% | +10% + 10 | +10 | +1 pp | +1 |
| 21 | +32% | +10% + 12 | +12 | +2 pp | +2 |
| 25 | +40% | +10% + 20 | +20 | +2 pp | +2 |
| 26 | +42% | +10% + 22 | +22 | +3 pp | +3 |
| 31 | +52% | +10% + 32 | +32 | +4 pp | +4 |
| 50 | +90% | +10% + 70 | +70 | +7 pp | +7 |
| 100 | +190% | +10% + 170 | +170 | +17 pp | +17 |

## Implementation and verification

### 1. Capture the current baseline

Run the existing expedition tests and both benchmark modes below before editing production code. Save the revision, working-tree changes, seeds, builds and counts. Repeat a sample to verify reproducibility. Use isolated test data.

### 2. Define the schedule in the catalog

- Replace the late rotation constants and `rotationBonuses` calculation in `app/Catalogs/ExpeditionCatalog.php` with named act thresholds and increments. Keep `completedRotations` for boss formation rules. Distinguish percentage multipliers from flat additions.
- Update `tests/Unit/ExpeditionCatalogTest.php` to assert fixed values for Acts 1, 5/6, 10/11 and every row in the example table. Keep the existing player stat-limit tests.
- Run `docker compose exec -T laravel.test php artisan test --filter=ExpeditionCatalogTest`. Confirm the late schedule fails under the old formula and passes with the new one.

### 3. Apply equipment and stats to every voyage encounter

- In `app/Actions/Expedition/StartExpeditionBattle.php`, resolve maximum equipment before deriving combat stats. Trace regular loadouts through `RollExpeditionEncounter` and preset fleets through `BuildBossFleet` and `BuildChallengeFleet`. Ensure generated equipment and combat snapshots agree. Keep overrides scoped to voyages.
- Replace `scaleForRotation` with one shared application of the act bonuses to enemy combatants. Preserve existing level caps, flagship bonuses, sprite identities and skill ownership.
- In `tests/Feature/ExpeditionTest.php`, compare Acts 15 and 16 across regular enemies, elites, bosses and their escorts. Verify all five part levels through the resulting stats, weapon type, rarity, enhancement and single application of bonuses. Confirm Act 20 to 21 adds the five-act increment alongside the usual per-act gains.
- Test near-cap and already-capped combatants, uncapped speed, battle reloads, unchanged player stats and unchanged campaign and challenge fleets. Run `docker compose exec -T laravel.test php artisan test --filter="Expedition|CombatEngine|Challenge"`.

### 4. Measure the combined change

Use the same seeds for each comparison. Measure the current build, maximum equipment alone, equipment with per-act growth, then the complete nine-stat schedule. Hold the retained Act 15 bonuses fixed in all new variants. Record the Act 15 to 16 transition separately and compare repeated bosses five acts apart.

Extend the opt-in benchmark reports where necessary to capture hit rates, critical hits per landed hit, damage from critical hits, first-turn frequency by side and round counts. Keep wins, wins with all ships intact, remaining hull and round-limit defeats. Check whether speed and evasion make one build disproportionately weaker or whether increased defense mainly creates timeouts.

### 5. Confirm the result

- Repeat the full comparison on a second seed set. Report results by encounter, build and route alongside the baseline. Flag any missed targets, sparse samples or sharp changes at five-act boundaries.
- Run `docker compose exec -T laravel.test php artisan test`. Keep exact formulas and snapshot assertions in the default suite. Keep large simulations opt-in.
- Update the unreleased Endless Voyage entry in `CHANGELOG.md` and add the measured results to this plan after implementation. Retain the earlier measurements for comparison.

## Benchmark protocol

### Fixed fleet snapshots

```powershell
docker compose exec -T -e BENCH_ACTS=1-21,25,26,30,31,40,50,100 -e BENCH_SEEDS=1-300 -e BENCH_NODE=boss laravel.test php artisan test tests/Benchmark/ExpeditionSnapshotBenchmark.php
```

Repeat with `BENCH_NODE=elite` and `BENCH_NODE=battle`. Pin `BENCH_VOYAGE_SEED` for matched encounters and vary it separately to sample different formations. Use seeds 301–600 for confirmation.

The synthetic fleet has a frigate and two sloops, each at full hull with hull +2. Run standard and heavy cannons separately. Rarity advances at Acts 1, 2, 4, 6 and 9 from common through legendary. Enhancement equals the act number capped at 10. Use level 8 at the first boss and the act cap thereafter.

Allocate `10 × act − 3 − 3 × min(act, 10)` points in order to attack, evasion, critical chance, accuracy, defense and hull up to the player limit. The fleet attacks the lowest-hull targets without using player skills. Boss skills remain active. Snapshots isolate combat difficulty and omit acquisition costs and voyage attrition.

### Route simulations

```powershell
docker compose exec -T -e BENCH_SEEDS=1-100 -e BENCH_MAX_ACT=50 -e BENCH_RUNS=elite-free:three,elite-seeking:three,elite-free:two laravel.test php artisan test tests/Benchmark/ExpeditionRouteBenchmark.php
```

Repeat with seeds 101–200 for confirmation. Keep the same decisions across versions.

- Spend points in snapshot order, then enhance weapons.
- At 50% fleet damage, prefer harbor, treasure, event, shop, battle and finally elite. Otherwise prioritize battles on elite-free routes and elites on elite-seeking routes.
- Prioritize recruits for empty slots, higher-rarity weapons, hull recovery at 25% damage, enhancements, skills and part upgrades in that order.
- Use ready equipped skills, then attack the lowest-hull targets. The bot never defends.

### Provisional route targets

Report boss wins divided by boss attempts separately from the percentage of voyages reaching the boss. Flag fewer than 20 attempts as sparse. Use snapshots to diagnose late encounters when few voyages reach them. Leave route targets unverified for those acts.

| Acts | Proposed boss win rate |
|---|---:|
| 1–2 | 80–95% |
| 3–5 | 65–80% |
| 6–10 | 50–70% |
| 11–15 | 40–60% |
| 16–20 | 30–50% |
| 21–30 | 15–35% |
| 31 onward | Declining across successive rotations |

## Historical benchmark results

“Before” and “after” refer to the earlier Windreaver, elite level and rotation changes. Neither column includes the proposed Act 16 equipment and nine-stat schedule.

### Boss wins in 300 full-hull battles per build, seeds 1–300

| Act | Standard before | Standard after | Heavy before | Heavy after |
|---|---:|---:|---:|---:|
| 1 | 280 | 280 | 190 | 190 |
| 2 | 49 (16 intact) | 208 (84 intact) | 11 | 150 |
| 3 | 86 | 86 | 59 | 59 |
| 7 | 36 | 36 | 3 | 3 |
| 15 | 200 | 200 | 198 | 198 |
| 16 | 278 | 267 | 205 | 199 |
| 25 | 298 | 296 | 297 | 299 |
| 30, 40, 50 | 300 | 300 | 300 | 300 |

Seeds 301–600 agree within sampling noise. For example, Act 2 gives 199 standard and 134 heavy wins.

### Earlier experiments

These experiments explain the current implementation. The new schedule above is awaiting measurement.

- **Act 2.** Removing Gale Runner gives 208 standard and 150 heavy wins. Removing Tradebreaker gives 211 and 77. Gale Runner was selected. Windreaver now falls between Act 1 (280/190) and Act 3 (86/59) for both builds.
- **Act 7.** Lowering escort enhancement by 2, 4 or 6 changed nothing: 35–37 standard and 2–4 heavy wins. Escort enhancement at that level is already low. The change was rejected, and the Act 7 spike remains a known mismatch.
- **Elite cap.** A voyage-only level-50 cap only affects the final tier, from Act 10. It raises elite wins at Acts 10–12 (heavy 114→126, 129→145). Elites still leave 18–32% of fleet hull, against 44–95% after regular battles.
- **Late growth.** The trial rates of 15% hull and 10% attack, with or without 3% defense, as well as 30% hull alone, 25% attack alone or 10% defense alone, all still win 300/300 at Acts 30–50. The late plateau bends only at about 60% hull, 40% attack and 10% defense per rotation (62–99 wins at Act 50). At 100% hull, 60% attack and 20% defense it collapses to 0–3 wins at Acts 40–50, with round-limit losses. The implemented trial of 15% hull and 10% attack per rotation left the late-game win rate at 100% in these samples.

### Route results (100 voyages each)

| Route | Act 1 boss reach | Act 1 boss win% (before / after) | Act 2 reach | Act 2 boss win% (before / after) |
|---|---:|---:|---:|---:|
| Elite-free, three ships | 34–37% | 76 / 88 | 28–30% | 83 / 67 (15–18 attempts) |
| Elite-seeking, three ships | 32–33% | 79 / 88 | 26–28% | 87 / 62 (13–15 attempts) |
| Elite-free, two ships | 34–38% | 79 / 88 | 30% | 64 / 79 (11–14 attempts) |

The before and after columns use different seed sets (1–100 and 101–200), and Act 1 is unchanged. The bot loses most voyages to regular Act 1 battles. They average about 31% fleet hull each, with no defending. Samples from Act 2 onward have fewer than 20 boss attempts and are flagged as sparse. Use the snapshot comparisons for those acts until a stronger route bot exists.

## Out of scope

- Early encounter retuning, including Act 7 Windreaver, requires a separate comparison so the late-game changes can be measured independently.
- Permanent progression, campaign bosses and ordinary Faction Challenges keep their existing rules.
- Player rewards, point limits, shop prices and recruitment odds stay fixed during this comparison.
- The planned changes require no UI, database schema or API contract changes.
