# Endless Voyage — Hybrid Enemy Scaling Progression

**Target document:** `plans/endless-voyage-hybrid-scaling.md`
**Status:** Implemented

## 1. Overview

Implement an endless enemy progression system combining natural level progression, equipment upgrades, enemy specialization, fleet modifiers and accelerating stat growth.

Each progression phase introduces a new challenge while allowing exceptional fleets to continue indefinitely.

### Design Goals

- Make early voyages accessible to new players.
- Reward efficient fleet building and resource management.
- Encourage investment in different combat stats.
- Make returning bosses progressively more dangerous.
- Prevent optimized builds from indefinitely outscaling enemies.
- Avoid excessive reliance on evasion and defense.
- Preserve the existing five-boss rotation.
- Allow unlimited act progression.

### Progression Overview

| Phase | Acts | Name | Primary Challenge |
|---|---|---|---|
| I | 1–5 | Fleet Assembly | Building a functional fleet |
| II | 6–10 | Build Development | Equipment progression |
| III | 11–15 | Build Validation | Maximum enemy equipment |
| IV | 16–30 | Endgame | Stat growth and specialization |
| V | 31–50 | Survival | Enemy modifiers |
| VI | 51–100 | Nightmare | Accelerating growth and skill combinations |
| VII | 101+ | Infinite Abyss | Unlimited difficulty |

## 2. Enemy Equipment Progression

Apply the same equipment progression to regular enemies, elites, bosses, flagships and escorts.

Preserve existing ship designs, weapon types, targeting behavior and faction identities.

| Act | Weapon Rarity | Enhancement | All Ship Parts |
|---|---|---:|---:|
| 1 | Common | +0 | +0 |
| 2 | Uncommon | +1 | +1 |
| 3 | Uncommon | +2 | +2 |
| 4 | Rare | +3 | +3 |
| 5 | Rare | +4 | +4 |
| 6 | Epic | +5 | +5 |
| 7 | Epic | +6 | +6 |
| 8 | Epic | +7 | +7 |
| 9 | Legendary | +8 | +8 |
| 10 | Legendary | +9 | +9 |
| 11+ | Legendary | +10 | +10 |

### Rules

- Equipment enhancement and ship part levels equal `min(10, act - 1)`.
- Apply upgrades to all five ship parts.
- Preserve existing enemy level progression and level 50 cap.
- Preserve the reduced Act 2 Windreaver formation.
- Preserve existing early elite formation reductions.
- Returning bosses retain their expanded formations.
- Replace the existing Act 16 maximum equipment threshold with Act 11.

## 3. Primary Stat Scaling

Primary stats consist of hull, ship attack and defense.

Hull bonuses are additive percentages of upgraded base hull. Attack and defense bonuses are flat additions unless explicitly expressed as percentages.

### Phase I — Fleet Assembly

**Acts 1–5**

Enemies rely entirely on natural levels and equipment progression.

- No additional stat bonuses.
- No fleet specializations.
- No fleet modifiers.
- Existing boss abilities remain active.

### Phase II — Build Development

**Acts 6–10**

Introduce gradual percentage bonuses.

| Act | Hull | Ship Attack | Defense |
|---|---:|---:|---:|
| 6 | +2% | +1% | — |
| 7 | +4% | +2% | — |
| 8 | +6% | +3% | — |
| 9 | +8% | +4% | — |
| 10 | +10% | +5% | — |

### Phase III — Build Validation

**Acts 11–15**

Enemies reach maximum equipment and continue gaining percentage bonuses.

| Act | Hull | Ship Attack | Defense |
|---|---:|---:|---:|
| 11 | +12% | +6% | — |
| 12 | +14% | +7% | — |
| 13 | +16% | +8% | — |
| 14 | +18% | +9% | — |
| 15 | +20% | +10% | — |

Retain the Act 15 percentage bonuses throughout all subsequent phases.

### Phase IV — Endgame

**Acts 16–30**

Apply the following additional bonuses every act, beginning at Act 16.

| Stat | Per Act |
|---|---:|
| Hull | +3% |
| Ship attack | +3 |
| Defense | +2 |

### Phase V — Survival

**Acts 31–50**

Increase the rate of primary stat growth.

| Stat | Per Act |
|---|---:|
| Hull | +5% |
| Ship attack | +5 |
| Defense | +3 |

### Phase VI — Nightmare

**Acts 51–100**

Increase the growth rate every ten acts.

| Acts | Hull per Act | Attack per Act | Defense per Act |
|---|---:|---:|---:|
| 51–60 | +7% | +7 | +4 |
| 61–70 | +9% | +9 | +5 |
| 71–80 | +11% | +11 | +6 |
| 81–90 | +13% | +13 | +7 |
| 91–100 | +15% | +15 | +8 |

### Phase VII — Infinite Abyss

**Acts 101 onward**

Continue accelerating indefinitely using the same ten-act progression.

| Acts | Hull per Act | Attack per Act | Defense per Act |
|---|---:|---:|---:|
| 101–110 | +17% | +17 | +9 |
| 111–120 | +19% | +19 | +10 |
| 121–130 | +21% | +21 | +11 |
| 131–140 | +23% | +23 | +12 |
| 141–150 | +25% | +25 | +13 |
| 151–160 | +27% | +27 | +14 |
| 201–210 | +37% | +37 | +19 |

For any act from 51 onward, calculate the current growth rate using the following formula.

```text
tier = floor((act - 51) / 10)

hullGrowth = 7 + (tier × 2)
attackGrowth = 7 + (tier × 2)
defenseGrowth = 4 + tier
```

Calculate cumulative bonuses using completed ten-act tiers and the remaining acts in the current tier. Avoid iterating through every previous act.

### Cumulative Primary Stat Bonuses

These values exclude fleet specializations and modifiers.

| Act | Hull Bonus | Ship Attack Bonus | Defense Bonus |
|---|---:|---:|---:|
| 1 | — | — | — |
| 5 | — | — | — |
| 10 | +10% | +5% | — |
| 15 | +20% | +10% | — |
| 16 | +23% | +10% + 3 | +2 |
| 20 | +35% | +10% + 15 | +10 |
| 25 | +50% | +10% + 30 | +20 |
| 30 | +65% | +10% + 45 | +30 |
| 40 | +115% | +10% + 95 | +60 |
| 50 | +165% | +10% + 145 | +90 |
| 60 | +235% | +10% + 215 | +130 |
| 70 | +325% | +10% + 305 | +180 |
| 80 | +435% | +10% + 415 | +240 |
| 90 | +565% | +10% + 545 | +310 |
| 100 | +715% | +10% + 695 | +390 |
| 150 | +1,765% | +10% + 1,745 | +940 |
| 200 | +3,315% | +10% + 3,295 | +1,740 |

## 4. Secondary Stat Scaling

Secondary stats increase every five acts beginning at Act 16.

The increases occur at Acts 16, 21, 26, 31 and continue at the same interval.

| Stat | Acts 16–30 | Acts 31+ | Existing Cap |
|---|---:|---:|---:|
| Accuracy | +1 pp | +2 pp | 150 |
| Evasion | +1 pp | +1 pp | 50 |
| Critical chance | +1 pp | +2 pp | 50 |
| Critical damage | +2 pp | +3 pp | 250 |
| Resilience | +1 pp | +1 pp | 30 |
| Speed | +1 | +1 | None |

`pp` represents percentage points added directly to the corresponding stat.

### Cumulative Secondary Bonuses

Values are shown before applying combat stat caps.

| Act | Accuracy | Evasion | Crit Chance | Crit Damage | Resilience | Speed |
|---|---:|---:|---:|---:|---:|---:|
| 15 | 0 | 0 | 0 | 0 | 0 | 0 |
| 16 | 1 | 1 | 1 | 2 | 1 | 1 |
| 21 | 2 | 2 | 2 | 4 | 2 | 2 |
| 26 | 3 | 3 | 3 | 6 | 3 | 3 |
| 31 | 5 | 4 | 5 | 9 | 4 | 4 |
| 41 | 9 | 6 | 9 | 15 | 6 | 6 |
| 51 | 13 | 8 | 13 | 21 | 8 | 8 |
| 76 | 23 | 13 | 23 | 36 | 13 | 13 |
| 101 | 33 | 18 | 33 | 51 | 18 | 18 |

Preserve the existing combat engine's hit chance limits and stat caps.

Continue primary stat progression after secondary stats reach their caps.

## 5. Enemy Fleet Specializations

Introduce specialized enemy fleets beginning at Act 11.

Each specialization provides predefined bonuses and encourages players to diversify their builds.

### Specialization Availability

| Acts | Regular Battle | Elite | Boss |
|---|---:|---:|---:|
| 1–10 | None | None | None |
| 11–15 | None | 50% | Guaranteed |
| 16–20 | 25% | Guaranteed | Guaranteed |
| 21–25 | 50% | Guaranteed | Guaranteed |
| 26–30 | 75% | Guaranteed | Guaranteed |
| 31+ | Guaranteed | Guaranteed | Guaranteed |

### Specialization Definitions

| Specialization | Bonuses |
|---|---|
| Fortress | +20% hull, +10% defense |
| Assassin | +5 pp critical chance, +15 pp critical damage |
| Phantom | +5 pp evasion, +3 speed |
| Artillery | +15% ship attack |
| Hunter | +10 pp accuracy, +5% ship attack |
| Vanguard | +5 speed, +5% ship attack |

Regular and elite fleets receive one randomly selected specialization from the available pool when eligible.

Boss fleets receive fixed specializations matching their identities.

| Boss | Specialization |
|---|---|
| Black Lantern | Hunter |
| Windreaver | Phantom |
| Iron Tyrant | Fortress |
| Stormbreaker | Artillery |
| Dread Sovereign | Assassin |

Apply specialization bonuses to the entire enemy fleet, including escorts.

## 6. Enemy Fleet Modifiers

Introduce additional fleet modifiers beginning at Act 31.

Modifiers stack with equipment, act progression and fleet specialization.

### Modifier Progression

| Acts | Modifiers per Fleet |
|---|---:|
| 1–30 | 0 |
| 31–50 | 1 |
| 51–100 | 2 |
| 101+ | 3 |

### Modifier Pool

| Modifier | Effect |
|---|---|
| Reinforced Hull | +25% hull |
| Armor Plating | +15% defense |
| Sharpshooter | +10 pp accuracy |
| Deadly Volley | +20 pp critical damage |
| Veteran Crew | +5 speed |
| Ruthless | +15% ship attack |

### Modifier Rules

- Apply modifiers to all enemy ships.
- Select modifiers without duplicates.
- Allow modifiers to complement the fleet specialization.
- Apply existing stat caps after all bonuses.
- Use deterministic selection based on the voyage seed, act and node.
- Preserve selections when reloading or resuming encounters.
- Generate modifiers independently of the player's current build.

## 7. Boss Progression

Preserve the existing five-boss rotation.

| Rotation Position | Boss | Primary Challenge |
|---|---|---|
| 1 | Black Lantern | Accuracy and consistent damage |
| 2 | Windreaver | Evasion and speed |
| 3 | Iron Tyrant | Durability |
| 4 | Stormbreaker | Damage output |
| 5 | Dread Sovereign | Critical damage and survivability |

### Boss Evolution

| Acts | Boss Improvements |
|---|---|
| 1–5 | Original abilities and introductory formations |
| 6–10 | Expanded formations and stronger equipment |
| 11–15 | Maximum equipment and fixed specialization |
| 16–30 | Continuous primary and secondary stat growth |
| 31–50 | One additional fleet modifier |
| 51–100 | Two modifiers and complementary captain skills |
| 101+ | Three modifiers and complete boss skill combinations |

### Advanced Boss Skills

Beginning at Act 51, supplement existing boss abilities with existing captain skills.

| Boss | Act 51+ | Additional Skill at Act 101+ |
|---|---|---|
| Black Lantern | Deadeye | Armor Piercing |
| Windreaver | Evasive Maneuver | Rapid Reload |
| Iron Tyrant | Defensive Formation | Emergency Repairs |
| Stormbreaker | Full Broadside | Rally the Fleet |
| Dread Sovereign | Rally the Fleet | Last Stand |

Preserve existing boss ability triggers, skill duration, activation restrictions and skill ownership.

Use the existing enemy captain skill activation system. Boss abilities retain priority when both systems are eligible during the same turn.

## 8. Enemy Stat Calculation

Calculate enemy stats on the server in the following order.

1. Resolve the enemy ship design and level.
2. Apply the act's weapon rarity and enhancement.
3. Apply the act's ship part upgrades.
4. Apply existing flagship bonuses.
5. Capture the resulting base combat stats.
6. Calculate cumulative act bonuses.
7. Resolve fleet specialization and modifiers.
8. Combine percentage bonuses additively against the captured base stats.
9. Apply flat stat additions.
10. Apply existing combat stat caps.
11. Save the final combatants in the battle snapshot.

### Calculation Example

An Act 50 enemy has the following upgraded base stats.

| Stat | Base |
|---|---:|
| Hull | 2,000 |
| Ship attack | 200 |
| Defense | 100 |

The fleet receives the Fortress specialization and Ruthless modifier.

| Stat | Calculation | Final |
|---|---|---:|
| Hull | 2,000 × (1 + 1.65 + 0.20) | 5,700 |
| Ship attack | 200 × (1 + 0.10 + 0.15) + 145 | 395 |
| Defense | 100 × (1 + 0.10) + 90 | 200 |

Keep weapon damage separate from ship attack scaling. Use existing half-up rounding conventions.

Never compound bonuses when resuming a battle.

## 9. Player-Facing Information

Display enemy progression information through the existing Endless Voyage interface.

### Voyage Overview

Display the current phase alongside the act number.

```text
Act 37 — Survival
```

### Encounter Preview

Show applicable enemy specializations and modifiers before committing to an encounter.

```text
Elite Fleet

Specialization
Fortress
+20% Hull
+10% Defense

Fleet Modifier
Ruthless
+15% Ship Attack
```

### Interface Changes

Extend existing expedition response types with server-calculated progression information.

| Field | Type | Purpose |
|---|---|---|
| `phase` | string | Current progression phase |
| `specialization` | string or null | Enemy fleet specialization |
| `modifiers` | string[] | Active fleet modifiers |
| `bonusEffects` | array | Specialization and modifier effects |

Use stable identifiers in API responses. Format names and descriptions in the frontend.

Reuse existing expedition endpoints and battle snapshots.

## 10. Implementation Tasks

### Task 1 — Progression Catalog

- [ ] Define seven progression phases in `ExpeditionCatalog`.
- [ ] Replace existing rotation-based stat bonuses.
- [ ] Implement equipment progression from Acts 1–11.
- [ ] Implement cumulative primary stat calculations.
- [ ] Implement secondary stat increments.
- [ ] Implement unlimited ten-act growth tiers.
- [ ] Centralize all balancing values in named constants.

### Task 2 — Enemy Equipment and Stats

- [ ] Update `RollExpeditionEncounter` to resolve scheduled equipment.
- [ ] Update `StartExpeditionBattle` to apply the same schedule to preset fleets.
- [ ] Apply scaling consistently to bosses, elites, escorts and regular enemies.
- [ ] Preserve existing level caps and weapon identities.
- [ ] Save final scaled stats in battle snapshots.

### Task 3 — Fleet Specializations

- [ ] Define specialization identifiers and bonuses.
- [ ] Implement act-based specialization availability.
- [ ] Assign fixed boss specializations.
- [ ] Implement deterministic regular and elite selection.
- [ ] Apply specialization bonuses and stat caps.

### Task 4 — Fleet Modifiers

- [ ] Define modifier identifiers and effects.
- [ ] Implement modifier count progression.
- [ ] Select unique modifiers deterministically.
- [ ] Combine modifier effects with specialization bonuses.
- [ ] Preserve selections across encounter reloads.

### Task 5 — Advanced Boss Progression

- [ ] Define complementary boss captain skill loadouts.
- [ ] Unlock additional skills at Acts 51 and 101.
- [ ] Preserve existing flagship abilities and activation priority.
- [ ] Use existing skill activation and consumption mechanics.

### Task 6 — Expedition Interface

- [ ] Expose progression phase and enemy effects through existing responses.
- [ ] Update TypeScript expedition interfaces.
- [ ] Display the current progression phase.
- [ ] Display enemy specializations and modifiers before encounter selection.
- [ ] Ensure previews match the resulting battle.

### Task 7 — Lightweight Verification

- [ ] Update existing catalog unit tests for the new scaling formulas.
- [ ] Check representative phase boundaries.
- [ ] Verify deterministic modifier selection and stat caps.
- [ ] Verify battle restoration preserves scaled stats.
- [ ] Run the TypeScript typecheck.
- [ ] Update the unreleased changelog entry.

## 11. Verification

Keep verification limited to focused, lightweight checks.

### Representative Act Boundaries

| Act | Expected Behavior |
|---|---|
| 1 | Common equipment with no bonuses |
| 6 | Percentage scaling begins |
| 11 | Maximum equipment and specialization availability |
| 16 | Primary and secondary stat growth begins |
| 31 | Increased growth and one modifier |
| 51 | Accelerating growth, two modifiers and additional boss skill |
| 101 | Three modifiers and second additional boss skill |
| 200 | Continued cumulative scaling |

### Targeted Checks

```powershell
docker compose exec -T laravel.test php artisan test --filter=ExpeditionCatalogTest
```

```powershell
npx tsc --noEmit -p .
```

Run only directly affected feature tests when necessary.

Gameplay balancing will be handled through normal playtesting and subsequent adjustments.

## 12. Acceptance Criteria

- [ ] All seven progression phases are implemented.
- [ ] Enemies reach maximum equipment at Act 11.
- [ ] Primary stats follow the cumulative progression table.
- [ ] Secondary stats respect existing combat caps.
- [ ] Enemy specializations begin at Act 11.
- [ ] Fleet modifiers begin at Act 31.
- [ ] Advanced boss skills begin at Act 51.
- [ ] Unlimited accelerating progression continues beyond Act 100.
- [ ] Encounter previews accurately describe enemy bonuses.
- [ ] Reloading an encounter cannot change or duplicate bonuses.
- [ ] Player progression remains unchanged.
- [ ] Campaign and Faction Challenge behavior remains unchanged.
- [ ] Targeted checks pass.

## 13. Out of Scope

- Large-scale automated battle simulations.
- Full voyage route simulations.
- Benchmark comparisons and statistical balance reports.
- Automated win-rate targets.
- Full regression suites and smoke tests.
- Player progression changes.
- Reward economy changes.
- New ship designs, weapons or captain skills.
- New boss characters.
- New backgrounds and weather effects.
- Leaderboards and permanent voyage rewards.
- Backward compatibility.
- README changes.

All balancing values remain adjustable through the progression catalog as gameplay feedback becomes available.
