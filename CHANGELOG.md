# Changelog

## 1.5.1

### Changed

- When all salvage ships of a size are busy, the dispatch dialog shows which ship will be ready first and how many days remain.

### Fixed

- Day reports preserve construction, salvage and research progress when another tab has older data.
- Completed salvage missions no longer appear again in later day reports. Ships sold before the report are excluded.

## 1.5.0

### Breaking changes

- The original migrations now store campaign days, ship and research completion days, dedicated salvage ships and dispatches, and battle repair costs. Existing development databases require a fresh schema. Back up any data you need before running `php artisan migrate:fresh`, which drops all tables.
- The home route moved from `/docks` to `/port`. Clients now use `player.currentDay` and `completesOnDay` for progress. The server clock and repair countdowns were removed.
- `POST /api/salvage` takes `salvageShipId`, `missionId` and `days`. Ship management adds `POST /api/salvage-ships`, `DELETE /api/salvage-ships/{ship}` and `DELETE /api/ships/{ship}`. Battle snapshots expose signed `levelModifiers` in place of `levelPenalties`.

### Port and campaign progression

- Port shows campaign progress and work in progress. Exploration and Faction Challenge battles advance one day on victory, defeat or timeout. Escapes and The Endless Voyage leave the calendar unchanged. Day reports group completed construction, research, salvage and unlocks.
- Start with a Skiff and build up to four dedicated salvage ships. Dispatch them for 2, 4, 6 or 8 days while combat fleets remain available.
- Sell ships for 25% of build and part upgrade costs. Equipped weapons return to inventory. Keep at least one completed combat ship.
- Sunk campaign ships return immediately for 1% of their build price each, limited to available gold. Repairs apply even after escape.

### Combat and rewards

- Rebalanced ship stats, weapon damage and accuracy. Part upgrades grant fixed gains by class and weapon damage rounds up after scaling.
- Level gaps beyond three now benefit the higher-level attacker as well as penalizing the lower-level attacker. Evasion caps at 70% and Critical Resistance at 50%. Resistance reduces critical chance proportionally.
- Regular enemies gain mastery by sea. Sea bosses, escorts and challenge fleets have their own mastery bonuses. Faction Challenge pays gold only, with 25% on repeat wins.

## 1.4.0

### Mastery Points

- Every level gained grants 5 shared Mastery Points, up to 245 at level 50. Spend them in the new Mastery Points tab of Captain's Quarters, separately for Sloops, Brigs, Frigates and Galleons, on any of the nine ship stats: +5 hull points or +1 to any other stat per point, up to 20 points per stat for each ship type. Points can go to ship types you have not built yet.
- Each ship type's mastery bonuses apply to every owned ship of that type, including ships built later, after part upgrades and before combat caps, in regular battles, boss battles and faction challenges. The Endless Voyage, enemies and the combat simulator are unaffected.
- All four ship types are shown side by side, and draft changes across them are applied or discarded together. Cap warnings consider only ships of each section's type.
- Confirmed points can only be removed with a reset, for 200 gold per point returned: reset one ship type, or reset all of them.
- Ship Management and Shipyard upgrade previews show the bonuses for the ship's own type. Battle victories report the Mastery Points earned, including from several levels gained at once.
- New API routes: `PUT /mastery` takes allocations grouped by ship type, and `POST /mastery/reset` takes a `shipType` or `all`. The game response includes `player.mastery` with shared totals and a `shipTypes` entry for each ship type, owned ships include `upgradedStats`, and battle rewards include `masteryPoints`. The `players.mastery_allocations` column was added in the original migration. Run a fresh migration.

### The Endless Voyage

- The voyage no longer ends at the first boss. Defeating an act boss offers elite spoils, repairs every ship afloat by 50%, and charts a fresh map for the next act. A run now ends only when a battle is lost or the voyage is abandoned.
- Each act fields enemies 6 levels stronger, raises the fleet level cap to the act boss's level (10 in Act 1, then 6 more per act up to 50), and sends tougher elite captains. Clearing an act also raises the fleet level by 1. Act bosses follow the sea bosses in order, scaled to 2 levels above the act's strongest regular enemies.
- New Trading Post stops sell four wares for doubloons: recruits, weapons, enhancements, part upgrades, skills and hull recovery. Buy as many as you can afford, then leave to sail on.
- Voyages now start with a fleet you build yourself. Spend 8 ship points on two or three ships (sloop 2, brig 3, frigate 4, galleon 5), give each a common weapon, distribute 6 upgrade points (up to +2 per upgrade) and pick one starting skill. Each unused ship point becomes 25 doubloons. Recruited ships come with a weapon for their type whose rarity rises with the act.
- Every fleet level gained grants a voyage point. Levels blocked by the act cap or level 50 still grant their points. Spend points from the fleet or hold panel on any ship part or weapon, including stored weapons, at any time outside battle.
- `POST /expedition` now takes `ships` and `skillId`. New route `POST /expedition/upgrades` spends voyage points. The `expeditions.fleet_id` column was removed and `upgrade_points` added in the original migration. Run a fresh migration.
- `POST /expedition/harbor` now takes an optional `shipId`. Sending no ship repairs every ship afloat.
- New API routes: `POST /expedition/shop` to buy an item and `POST /expedition/shop/leave` to leave. The `won` expedition status was removed, and battle results report `expedition.actCleared`.

### Endless Voyage balance

- A two-ship fleet starts with 100 doubloons and a three-ship fleet with 50, plus 25 for each unused ship point.
- A fleet with fewer than three ships is always offered a recruit after its first victory, at every Trading Post, and after every elite and boss. Elites always offer a recruit or a weapon, and bosses always offer a weapon.
- In the first act, elites met before the mid-act harbor sail with one escort fewer.
- Enemy progression now runs in seven phases: Fleet Assembly (Acts 1–5), Build Development (6–10), Build Validation (11–15), Endgame (16–30), Survival (31–50), Nightmare (51–100) and Infinite Abyss (101+). The voyage shows the phase next to the act.
- Every voyage enemy, including elites, bosses and escorts, follows one equipment schedule: weapons rise from common in Act 1 to legendary from Act 9, and weapon enhancement and all five ship parts equal the act minus one, reaching +10 at Act 11. A returning boss still brings an extra escort if it has room.
- Enemies gain 2% hull and 1% ship attack per act from Act 6 to Act 15. From Act 16 they gain flat attack, flat defense and hull every act: +3% hull, +3 attack and +2 defense through Act 30, then +5%, +5 and +3 through Act 50. From Act 51 the rate rises every ten acts without limit (+7%, +7, +4, then +2%, +2 and +1 more per tier).
- From Act 16, accuracy, evasion, critical chance, critical damage, resilience and speed rise every five acts, faster from Act 31. The usual stat caps still apply.
- From Act 11, enemy fleets may sail with a specialization: Fortress, Assassin, Phantom, Artillery, Hunter or Vanguard. Bosses always use their own (Black Lantern Hunter, Windreaver Phantom, Iron Tyrant Fortress, Stormbreaker Artillery, Dread Sovereign Assassin). Elites always have one from Act 16 and regular battles from Act 31.
- From Act 31, enemy fleets carry fleet modifiers: one through Act 50, two through Act 100 and three after that, chosen from Reinforced Hull, Armor Plating, Sharpshooter, Deadly Volley, Veteran Crew and Ruthless.
- From Act 51, bosses also use a captain skill, and a second one from Act 101. Their own boss abilities still go first.
- Specializations and modifiers are rolled with the encounter, so reloading cannot change them. The encounter dialog lists them before you engage. Expedition responses include `phase`, and each encounter includes `specialization`, `modifiers` and `bonusEffects`.
- The Windreaver sails without Gale Runner on its first appearance in Act 2. Its returning fleet is unchanged.
- Voyage elites sail at no higher than level 50, so the final Faction Challenge captain no longer carries a level-gap penalty against a capped fleet. Their flagship bonuses are unchanged, and Faction Challenges keep their level 55 boss.
- Buying hull mastery points and a hull upgrade for the same ship in one purchase now keeps both increases and the ship's existing damage.
- Completing a non-combat stop raises the fleet level by 1.
- Weapon rewards and Trading Post weapons rise in rarity with each act, up to legendary, and elites and bosses roll at the next act's odds. Some weapons come already enhanced.
- New Trading Post prices: recruits cost 60 (sloop), 80 (brig), 100 (frigate) or 140 (galleon). Enhancements cost 40, part upgrades 35 and hull recovery 25. Weapons cost 35, 65, 110, 170 and 250 from common to legendary.
- The harbor mends one ship by 40% or every ship by 15%, or fits a part upgrade. Hull recovery rewards restore 30%, and storms deal 10% damage.
- Charts now always keep an elite-free middle route. The mid-act stop always has a harbor in the middle row, while its other rows can be a harbor, Trading Post or treasure. Every route can still reach a harbor at mid-act, and both a harbor and a Trading Post before the boss.

### Endless Voyage fixes

- Voyage battles now place ships in the fleet's formation order. Before, they followed the order in which the ships joined the fleet.
- Recruiting many ships of the same design no longer fails after the twelfth copy. Ship name numerals now continue past XII.

## 1.3.0

### Upgrade notes

- The `owned_weapons.stashed` column was added to the existing `create_player_docks` migration, so existing databases need a fresh migration.
- Combat `RULES_VERSION` is now 3. Battles stored under version 2 may resolve differently and should not be resumed.
- `.env.example` now uses `SESSION_DRIVER=redis`. Update your environment if you copy settings from it.
- New API routes: `GET /world`, `GET /challenges/roster`, `POST` and `DELETE /weapons/{weapon}/stash`, and `DELETE /weapons/{weapon}` to sell a stashed weapon.
- The service worker art cache was renamed to `art-v5`, so clients download the updated ship sprites and portraits once.

### Weapons, stash, and selling

- The weapon inventory now holds up to 100 weapons, counting equipped weapons, spares, and the weapons of ships under construction. When it is full, you cannot buy weapons or order a new ship.
- A new stash holds up to 100 more weapons. Move unequipped weapons there from Weapons Management, and return them to the inventory when you need them. Stashed weapons cannot be equipped or enhanced.
- Sell stashed weapons for 30% of the gold invested in them: the purchase price plus every enhancement paid for. Selling asks for confirmation.
- Weapons Management and the Foundry show weapons in an inventory grid with capacity counts. Equipped weapons are marked, and weapons on ships under construction appear greyed out.

### Faction skills and combat

- Faction skills now affect whole fleets. Crimson Fury, Deceptive Tactics, Riding the Tide, Reaver’s Resilience, and Royal Command buff every allied ship. Blackwake Terror weakens every enemy ship without choosing a target. Their values were rebalanced. See the player guide for details.
- Faction Challenge opponents now use their faction skill from round 3.
- Boss skills can now target the whole enemy fleet.
- Updated combat animations, with volleys drawn between ships and floating damage numbers that stack on repeated hits.
- Ship sprites were re-exported at a smaller size and are drawn slightly larger in battle.

### Docks and interface

- Ships under construction show a progress bar and countdown in Ship Management, and cannot have their parts or weapon changed until they are finished.
- A volume button opens master, music, and sound effects sliders from anywhere in the game.
- Defeated captains and bosses are marked with a Defeated stamp.

### Performance and fixes

- Exploration and Faction Challenge data now load through their own endpoints and are prefetched, so those pages open faster.
- Completed salvage is collected only when a voyage has actually finished, skipping unnecessary work on each request.
- New unlock notifications no longer crash the game when browser storage is unavailable or corrupted.
- The equip button resets after equipping a weapon, so further actions on that weapon are available straight away.

### Documentation

- Added a player guide in `references/DOCS.md`.

## 1.2.0

### Upgrade notes

- The rare enemy faction ID changed from `ghost` to `dreadtide-legion`, and its ship design IDs now use the `dreadtide-legion-` prefix. Existing battle data that references the old IDs may need manual migration. This release includes no migration for those IDs.
- The `challenge_victories` table was added to the existing `create_battles` migration, so existing databases need a fresh migration to use Faction Challenges.
- Faction entries no longer include a `badge` index. Each faction badge is now served as its own image at `/assets/factions/{id}.webp`.
- Fleet, inventory, and skill mutations now return only the affected game data. API clients that previously replaced their full game state with these responses should merge the returned updates into their existing state.

### Gameplay

- Each of the six playable factions grants an exclusive captain skill. Onboarding previews each skill, and the Captain’s Quarters shows your faction’s skill. It is available automatically in battle alongside up to three researched skills from your active preset.
- Redesigned faction selection in onboarding. Pick a faction from the list to see its badge, motto, lore, and exclusive skill in a details panel. The first faction is selected by default. Join Faction opens a confirmation dialog instead of a separate review page.
- The Dreadtide Legion takes over the rare encounter slot from ghost fleets. It appears in 1% of regular battle missions, and defeating it awards double the usual victory gold and XP.
- Refreshed faction badges, character artwork, and pirate ship art. The Dread Sovereign also has updated ship portraits and battle artwork. Faction skill icons are now centered and fill their frames.
- Ships now float gently and leave a wake, with ripples along the hull and foam at the bow. A sinking ship leaves spreading rings.
- Battle skies come alive: rain falls and splashes on the sea in rainy weather, lightning flashes in storms, and the vortex whirls overhead.
- On the sea chart, a summary panel beside the sea list shows the level range, danger, and status of the sea you hover or have open. The panel stays hidden while no sea is hovered or open. On small screens and touch devices, a sea’s level range and danger appear in its dialog instead.

### Tavern and Faction Challenge

- The new Tavern, reachable from the Docks, gathers game modes beyond exploration.
- Faction Challenge: each of the seven factions fields nine captains and a faction boss, every one with a fixed three-ship fleet of their own faction. Captains unlock in roster order, and their fleets grow stronger with each tier. Through tier 3, captains use only single-target weapons. The boss commands a strengthened flagship armed with a fully enhanced legendary weapon.
- The first win against a captain pays 250 XP and 3,000 gold per tier, and the boss pays double that. Each replay pays 25% of the first-win reward.
- After a challenge battle, you return to that faction’s roster.
- Captain portraits appear on the challenge roster and in battle.

### Performance and combat simulator

- Game art is cached between visits by a service worker, so images download only once and again only when they are replaced.
- Load the battle renderer only when entering battle and use smaller ship portraits in menus. Partial game updates and timer changes reduce data transfers and unnecessary redraws.
- The standalone combat simulator now uses the same server-side combat engine as live battles. A simulated battle can be resumed after refreshing the page within the same session. The simulator supports faction skills, including the Dreadtide Legion’s Soul Harvest, which restores hull based on the damage dealt.

## 1.1.0

- Choose from six cosmetic factions during onboarding, each with its own badge, colors, motto, and lore. Your faction badge also appears in the game banner.
- Battle missions draw opponents from rival factions, with a 1% chance of encountering a ghost fleet. Boss fleets sail under their own faction colors and feature unique flagship art and battle backgrounds.
- Updated ship portraits and combat sprites, added weather and lighting variants to battle scenes, and added flagship portraits to exploration.
- Increased base battle victory gold from 400 to 500 per tier, salvage gold from 2,000 to 3,000 per tier per hour, and boss victory gold by 50%.
- Replaced Surrender with Escape Battle and updated the battle summary to show when your fleet escaped.
- Synchronized countdowns with server time and added in-game notifications when construction, repairs, salvage, or research finish. Common actions now show confirmation notices.
- Preloaded frequently used artwork, added loading indicators to charts and battle scenes, and added a fade-in for background music outside battle.

### Upgrade notes

- Existing 1.0.0 saves need a fresh database or a manual data migration. The ship faction identifiers and ship design IDs changed, and the `player_docks.faction` column was widened in its original migration. No upgrade migration is included.
- The battle API now uses `escape` for the action and `escaped` for the outcome, replacing `surrender` and `surrendered`.
- The standalone `/combat` simulator now requires `COMBAT_SIMULATOR=true`. Apache now sends cache headers for static assets when `mod_headers` is enabled.

## 1.0.0

Initial release of Naval Battle.

- Choose a faction, build and upgrade ships, equip weapons, and manage multiple fleets.
- Research captain skills and save skill loadout presets.
- Explore new seas, dispatch salvage missions, and unlock further areas by defeating bosses.
- Fight turn-based missions against generated enemy fleets, earn experience, and repair ships after battle.
- Rename your player and adjust audio volume in settings.
