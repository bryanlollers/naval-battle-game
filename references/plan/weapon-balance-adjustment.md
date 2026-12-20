# Weapon Balance Adjustment

Adjust six weapon families for players and enemies through the shared weapon catalog.

| Weapon | Common +0 | Accuracy | Catalog damage per hit | Legendary +10 |
|---|---:|---:|---:|---:|
| Scatter Cannon | 10 → 5 | 80% → 70% | 25% | 13.125 |
| Heavy Cannon | 36 → 55 | 65% → 75% | 275% | 144.375 |
| Mortar | 40 → 75 | 55% → 70% | 375% | 196.875 |
| Volley Cannon | 18 → 22 | 60% → 70% | 110% | 57.750 |
| Carronade | 17 → 26 | 80% | 130% | 68.250 |
| Long Gun | 18 | 100% → 120% | 90% | 47.250 |

Damage values exclude ship Attack.

## Implementation

- Update the weapon catalog and allow challenge escorts with at least 100% weapon accuracy.
- Keep the 95% hit chance cap, target selection, hit counts, prices, rarity multipliers and enhancement bonuses.
- Leave all other weapons, ship stats, upgrades, mastery, combat formulas and skills unchanged. No frontend or database changes are needed.

## Verification

- Check common and Legendary damage, accuracy, challenge escort selection and the Long Gun hit chance cap.
- Verify targeting with one, two and three surviving enemies, including Carronade firing once against a lone enemy.
- Run `docker compose exec -T laravel.test php artisan test` and review the diff. Skip smoke tests.
