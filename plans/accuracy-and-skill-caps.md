# Raise permanent accuracy to 150% and separate temporary skill effects

Players can invest in accuracy up to 150%. At that limit, Deadeye still adds 20 percentage points for its duration. Apply the same rule to temporary evasion effects while keeping permanent evasion capped at 50%. Final hit chance stays between 10% and 95%.

## Implementation order

Begin implementation once requested. Read both project rule files before changing code.

1. **Set permanent limits.** In `Combatant::STAT_CAPS`, raise accuracy from 100 to 150. Keep the existing order in `effectiveStats`. Apply ship upgrades, add mastery, then cap once. Discard excess points before combat so they cannot absorb debuffs. Verify permanent values at 149, 150 and 151 with `php artisan test --filter=MasteryTest`.
2. **Resolve temporary effects per hit.** In `CombatEngine::resolveHit`, add the sum of active modifiers to each capped stat. Keep a zero floor and remove the upper limit for temporary accuracy and evasion. Use the attacker's accuracy and target's evasion. Preserve effect stacking, expiration and weapon accuracy. Run `php artisan test --filter=CombatEngineTest` against the cases below.
3. **Verify shared consumers.** Check that GameController and ExpeditionController expose the updated permanent caps through the existing mastery payload. Verify mastery warnings, shipyard previews and expedition upgrades use 150 for accuracy and 50 for evasion. Keep temporary effects out of saved stats and upgrade previews. Update stale fixtures and assertions. Run `php artisan test --filter="MasteryTest|ExpeditionTest|CombatSimulatorTest|CombatEngineTest"` and `npm test`.

## Combat acceptance checks

Calculate hit chance in percentage points with `clamp(effectiveAccuracy × weaponAccuracy / 100 − effectiveEvasion − levelPenalty, 10, 95)`. Use deterministic rolls on either side of the expected threshold. The examples assume equal levels and 50% permanent target evasion.

| Permanent accuracy | Weapon | Active effects | Effective accuracy | Effective evasion | Hit chance per shot |
|---:|---|---|---:|---:|---:|
| 150% | Scatter Cannon | None | 150% | 50% | 70% |
| 150% | Scatter Cannon | Deadeye | 170% | 50% | 86% |
| 150% | Scatter Cannon | Deadeye and Suppressing Fire on attacker | 150% | 50% | 70% |
| 150% | Scatter Cannon | Deceptive Tactics on defender | 150% | 65% | 55% |
| 150% | Long Gun | Deadeye | 170% | 50% | 95% |
| 100% | Mortar | None | 100% | 50% | 10% |

- Start with 160 raw accuracy. Suppressing Fire alone must reduce capped accuracy to 130. After expiration, accuracy returns to 150.
- After Deadeye expires, Scatter Cannon returns to 70% per shot. Confirm the stored stats never change.
- Cover a nonzero level penalty before the final clamp and a debuff larger than the affected stat to verify the zero floor.

## Out of scope

- Weapon tuning, skill magnitudes, durations and critical stats remain unchanged to isolate the effect of the cap change.
- No migration, mastery reset or API shape change is needed because allocations store points and the server supplies permanent caps.
