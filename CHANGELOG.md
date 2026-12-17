# Changelog

## 1.2.0 (Unreleased)

### Upgrade notes

- The rare enemy faction ID changed from `ghost` to `dreadtide-legion`, and its ship design IDs now use the `dreadtide-legion-` prefix. Existing battle data that references the old IDs may need manual migration. This release includes no migration for those IDs.
- Fleet, inventory, and skill mutations now return only the affected game data. API clients that previously replaced their full game state with these responses should merge the returned updates into their existing state.

### Gameplay

- Each of the six playable factions grants an exclusive captain skill. Onboarding previews each skill, and the Captain’s Quarters shows your faction’s skill. It is available automatically in battle alongside up to three researched skills from your active preset.
- The Dreadtide Legion takes over the rare encounter slot from ghost fleets. It appears in 1% of regular battle missions, and defeating it awards double the usual victory gold and XP.
- Refreshed faction badges, character artwork, and pirate ship art. The Dread Sovereign also has updated ship portraits and battle artwork.
- Ships now float gently and leave a wake, with ripples along the hull and foam at the bow. A sinking ship leaves spreading rings.
- Battle skies come alive: rain falls and splashes on the sea in rainy weather, lightning flashes in storms, and the vortex whirls overhead.

### Performance and combat simulator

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
