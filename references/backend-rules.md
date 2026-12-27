# Backend Rules

Rules and conventions for Laravel code in `app/`, `routes/`, `database/` and `tests/`.

## Directory Structure

The backend follows standard Laravel conventions. Code is grouped by type in the default `app/` folders:

```
app/
├── Actions/              # Single-purpose use cases (CompleteOnboarding, SaveActiveFleet, ...)
├── Catalogs/             # Static game definitions (ShipCatalog, WeaponCatalog, ...)
├── Data/                 # Readonly value objects and DTOs (ShipDesign, ShipStats, ...)
├── Enums/                # Backed enums (ShipType, WeaponRarity, ...)
├── Http/
│   ├── Controllers/      # Controllers, extending the base Controller
│   ├── Middleware/       # Custom middleware (RequirePlayer, ...)
│   ├── Presenters/       # Response assembly shared by controllers (GamePresenter, ...)
│   └── Requests/         # Form requests, when validation outgrows the controller
├── Models/               # Eloquent models (User, Player, OwnedShip, FleetSlot, ...)
└── Providers/
```

- Use `php artisan make:*` generators where one exists, so new classes land in the standard folder and namespace.
- Namespaces follow the folders, e.g. `App\Models\OwnedShip`, `App\Enums\ShipType`.

## Naming

- Name classes the Laravel way: `<Name>Controller`, singular model names, verb-first Action names (`SaveActiveFleet`).
- Actions expose one public `execute(...)` method.

## Where Logic Lives

- Business rules live in Actions and Models, not in controllers.
- Controllers validate input, call an Action and return a response.
- Presenters build response arrays from models and catalogs, so a full load and partial updates share the same serialization. They hold no business rules.
- Static game definitions (ships, weapons, stats) live in Catalogs and Enums, not in the database. The database stores only player-owned state and references catalog entries by string id (`design_id`, `weapon_design_id`).
- Value objects in `Data/` are `final readonly` and validate their own invariants in the constructor.
- Put limits and balancing numbers in named constants or enum methods (`ShipUpgrades::MAX_LEVEL`, `WeaponDesign::MAX_ENHANCEMENT`, `ShipPart::bonusPercentPerLevel()`), never as repeated literals.

## Data and Validation

- Validate before loading the target record, so the response does not depend on whether the record exists or is owned.
- Scope every player-owned lookup through the player's relationships (`$player->ships()->findOrFail($id)`). A record that belongs to someone else returns 404.
- Writes that touch several rows run in `DB::transaction(..., 3)` and lock the parent row with `lockForUpdate()`.
- Back invariants with database constraints (unique, foreign keys with cascade) as well as code.
- Cast every model column that is not a string: enums to their enum class, numbers to `integer`.

## API Responses

- JSON API routes live in `routes/api.php` behind `auth:sanctum`. Routes that need a player also go behind `RequirePlayer`.
- Send enum **values** (`naval`, `sloop`, `common`), never display labels. The frontend formats them for display.
- Use camelCase keys in JSON (`hullPoints`, `shipIds`).
- Return `204 No Content` for actions that have nothing to return.
- Don't add routes the frontend does not call.

## Migrations

- The project is in development: **no backward compatibility**. Change the original migration instead of adding a migration that alters it, and remove unused columns outright. After editing migrations, run `php artisan migrate:fresh`.

## Tests

- Feature tests cover HTTP behaviour: status codes, ownership scoping, validation. Unit tests cover Catalogs and Data objects.
- Run tests in the container: `docker compose exec -T laravel.test php artisan test`.
- Do not run smoke tests on every task. The user will ask for one.
