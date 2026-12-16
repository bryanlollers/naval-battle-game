# Changelog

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
