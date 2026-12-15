# Naval Battle

Naval Battle is a turn-based naval strategy game. Choose a faction, build and outfit your fleets, and command them in battle. As your captain gains experience, research skills and challenge the bosses that guard the route to new seas.

Version **1.0.0** covers the full progression from choosing a faction to defeating the final sea boss. See the [changelog](CHANGELOG.md) for release details.

## How to play

1. **Choose a faction.** Sign up, name your player, join the Naval or Pirate faction, and head to the Docks.
2. **Assemble your fleet.** Build and upgrade ships at the Shipyard. Acquire and enhance weapons at the Foundry, equip your ships, and organize them into fleets.
3. **Explore and fight.** Dispatch fleets on salvage missions or lead them in turn-based battles against enemy fleets. Earn experience and let ships lost in battle finish repairs before deploying them again.
4. **Research captain skills.** Visit the Captain's Quarters to research skills and save loadout presets for battle.
5. **Challenge sea bosses.** Meet the captain level requirement and defeat the boss to conquer the sea. Defeating a sea boss opens the next sea when one is available.

Use Settings to change your player name and adjust audio volume.

## Run locally

Install Docker with the Compose plugin and Node.js 22.12 or later, with npm. Compose runs the Laravel application, MySQL, and Redis. Run the following commands from the repository root.

Copy `.env.example` to `.env` on first setup. In PowerShell, run `Copy-Item .env.example .env`. In Bash, run `cp .env.example .env`.

```sh
docker compose up -d --build
docker compose exec -T laravel.test composer install
docker compose exec -T laravel.test php artisan key:generate
docker compose exec -T laravel.test php artisan migrate
npm ci
npm run build
```

Open [http://localhost:8000](http://localhost:8000) and select **Sign Up** to start a new game. Generate the application key only during initial setup.

Run `npm run build` after frontend changes. To stop the local stack, run `docker compose down`.

## Development

The backend uses Laravel and MySQL. The frontend uses React and TypeScript, with Vite for builds and PixiJS for battle rendering.

| Directory | Contents |
|---|---|
| [app/](app/) | Game catalogs, models, HTTP controllers, and the combat engine |
| [routes/](routes/) | Web routes and authenticated gameplay API routes |
| [resources/js/](resources/js/) | Game screens, client state, and battle rendering |
| [database/migrations/](database/migrations/) | Database schema |
| [tests/](tests/) | PHP and JavaScript tests |

With the local stack running and dependencies installed, run the checks from the repository root.

```sh
docker compose exec -T laravel.test php artisan test
npm test
npm run typecheck
```
