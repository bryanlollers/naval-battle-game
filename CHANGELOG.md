# Changelog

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
