import { HullBar } from '../../shared/HullBar';
import { Application, Assets, Container, Graphics, Rectangle, Sprite, Text, Texture } from 'pixi.js';
import { Fragment, useEffect, useMemo, useRef, useState } from 'react';
import { Crosshair, LocateFixed, TriangleAlert } from 'lucide-react';
import { Spinner } from '../../shared/imageLoading';
import { WeaponName } from '../../shared/WeaponName';
import { targetingLabel } from '../../shared/weaponData';
import { backgroundUrl } from './backgrounds';
import { OceanBackground, useReducedMotion } from './OceanBackground';
import { RainLayer } from './RainLayer';
import type { RainDraw } from './RainLayer';
import type { BackgroundId } from './backgrounds';
import { gridColumns, gridPoint, gridRows, modifierText, plannedTargets, untilAttack } from './battle';
import type { Battle, Hit, Unit } from './battle';
import type { Volley } from './serverBattle';
import { VolleyLayer } from './VolleyLayer';
import { shipSheetUrl, shipSprites } from '../../shared/shipSprites';
import { waterShip } from './water';
import { Tooltip } from '../../shared/Tooltip';

// Square battlefield. gridOffsetY centers the formation (grid plus the tallest sprites) vertically.
const width = 1440;
const height = 1440;
const gridOffsetY = 410;
const scene = { width, height };
const hullNudge = 0.15;
// Keep at or below the sheet frame height (about 370-475 px); larger values blur the sprites.
const spriteHeight = { sloop: 193, brig: 220, frigate: 242, galleon: 275 };

const activeColor = 0xffd185;
const playerColor = 0x4fe3dc;
const targetColor = 0xff8371;
/** Tint applied to a ship sprite while it flashes from a hit. */
const hitTint = 0xff4a3d;
const pulseSeconds = 2.6;

/** Corner points of a grid cell in canvas coordinates, for Graphics.poly. */
function cellPolygon(row: number, column: number) {
    return [[row - 0.5, column - 0.5], [row - 0.5, column + 0.5], [row + 0.5, column + 0.5], [row + 0.5, column - 0.5]]
        .flatMap(([r, c]) => {
            const { x, y } = gridPoint(r, c);
            return [x, y + gridOffsetY];
        });
}

// Development overlay for the 4×3 placement grid. Open the page with ?grid to show it.
const showGrid = new URLSearchParams(window.location.search).has('grid');
const playerRows = [2, 3];

function gridLayer() {
    const layer = new Container();
    for (const row of gridRows) {
        for (const column of gridColumns) {
            const color = playerRows.includes(row) ? playerColor : targetColor;
            layer.addChild(new Graphics().poly(cellPolygon(row, column))
                .fill({ color, alpha: 0.08 }).stroke({ color, width: 2, alpha: 0.7 }));
            const center = gridPoint(row, column);
            const label = new Text({ text: `${row},${column}`, style: { fill: color, fontSize: 16, fontWeight: 'bold' } });
            label.anchor.set(0.5);
            label.position.set(center.x, center.y + gridOffsetY);
            layer.addChild(label);
        }
    }
    return layer;
}

export type ShipLayout = ReturnType<typeof layout>;

function layout(unit: Unit) {
    const sheet = shipSprites[unit.sprite];
    const frame = sheet.se;
    const scale = spriteHeight[unit.type] / (frame.scaleHeight ?? frame.height);
    const { x, y } = gridPoint(unit.row - hullNudge, unit.column);
    return { unit, sheet, frame, scale, x, y: y + gridOffsetY };
}

interface Props {
    battle: Battle;
    background: BackgroundId;
    /** Player is choosing targets for the active ship's weapon. */
    selecting: boolean;
    numbered: boolean;
    selected: string[];
    onSelect: (id: string) => void;
    /** Ships to mark as targeted; when omitted, the targets planned for the active ship. */
    aimed?: string[];
    volleys?: Volley[];
    /** Called once the battlefield is on screen (or its fallback is). */
    onReady?: () => void;
}

/** Matches the hit animation duration in app.css. */
const hitDisplayMs = 1600;
/** How long a damaged ship stays tinted red. */
const hitFlashMs = 450;

/** Mount with a new key whenever the fleets change: the scene is built once from battle.units. */
export function BattleScene({ battle, background, selecting, numbered, selected, onSelect, aimed, volleys = [], onReady }: Props) {
    const mount = useRef<HTMLDivElement>(null);
    const [status, setStatus] = useState<'loading' | 'ready' | 'failed'>('loading');
    const render = useRef<(battle: Battle, selected: string[], selecting: boolean, flashing: string[], aimed: string[] | undefined) => void>(null);
    const lastHit = battle.hits.at(-1);
    const [flashes, setFlashes] = useState<readonly Hit[]>([]);
    const flashing = useMemo(() => flashes.map((hit) => hit.target), [flashes]);
    const reducedMotion = useReducedMotion();
    const latest = useRef({ battle, selected, selecting, flashing, aimed });
    const [fleetLayout] = useState(() => battle.units.map(layout));
    const oceanUrl = backgroundUrl(background);
    const waterShips = useMemo(() => fleetLayout.map(({ unit, x, y }) =>
        waterShip(unit.id, unit.type, x, y, spriteHeight[unit.type], battle.hp[unit.id] > 0)), [fleetLayout, battle.hp]);
    const float = useRef<((bobs: ReadonlyMap<string, number>, seconds: number | null) => void) | null>(null);
    const rain = useRef<RainDraw | null>(null);
    // Damage numbers are removed once their fade ends, so they never linger even if the CSS animation does not run.
    const [fadedHit, setFadedHit] = useState<number | null>(null);
    const lastSequence = lastHit?.sequence;

    useEffect(() => {
        if (lastSequence === undefined) return;
        const timer = window.setTimeout(() => setFadedHit(lastSequence), hitDisplayMs);
        return () => window.clearTimeout(timer);
    }, [lastSequence]);

    const readyCallback = useRef(onReady);
    readyCallback.current = onReady;
    const [oceanReady, setOceanReady] = useState(false);
    const loaded = status !== 'loading' && oceanReady;
    useEffect(() => {
        if (loaded) readyCallback.current?.();
    }, [loaded]);

    useEffect(() => {
        latest.current = { battle, selected, selecting, flashing, aimed };
        render.current?.(battle, selected, selecting, flashing, aimed);
    }, [battle, selected, selecting, flashing, aimed]);

    const lastFlashedSequence = useRef(-Infinity);
    const flashTimers = useRef(new Set<number>());
    useEffect(() => {
        const damaging = battle.hits.filter((hit) => hit.sequence > lastFlashedSequence.current && !hit.missed && !hit.status);
        lastFlashedSequence.current = Math.max(lastFlashedSequence.current, ...battle.hits.map((hit) => hit.sequence));
        if (damaging.length === 0) return;
        setFlashes((current) => [...current, ...damaging]);
        const timer = window.setTimeout(() => {
            flashTimers.current.delete(timer);
            setFlashes((current) => current.filter((hit) => !damaging.includes(hit)));
        }, hitFlashMs);
        flashTimers.current.add(timer);
    }, [battle.hits]);
    useEffect(() => {
        const timers = flashTimers.current;
        return () => timers.forEach((timer) => window.clearTimeout(timer));
    }, []);

    useEffect(() => {
        const host = mount.current;
        if (!host) return;
        let disposed = false;
        let initialized = false;
        const app = new Application();
        const frameTextures: Texture[] = [];
        const assetUrls = [...new Set(fleetLayout.map(({ unit }) => shipSheetUrl(unit.sprite)))];

        async function load() {
            const shown = (host?.clientWidth ?? width) * (window.devicePixelRatio || 1) / width;
            await app.init({ width, height, resolution: Math.min(2, Math.max(1, shown)), preference: 'webgl', backgroundAlpha: 0, autoStart: false });
            initialized = true;
            if (disposed) {
                app.destroy();
                return;
            }
            // Left loaded when the scene closes, so the next battle draws these sheets at once.
            const textures = await Assets.load<Texture>(assetUrls);
            if (disposed) return;
            for (const url of assetUrls) {
                const source = textures[url].source;
                if (source.autoGenerateMipmaps) continue;
                source.autoGenerateMipmaps = true;
                source.mipmapFilter = 'linear';
                source.updateMipmaps();
            }
            if (showGrid) app.stage.addChild(gridLayer());

            const highlights = new Container();
            const fleet = new Container({ sortableChildren: true });
            app.stage.addChild(highlights, fleet);
            const vessels = fleetLayout.map(({ unit, x, y, frame, scale }) => {
                const vessel = new Container({ x, y, zIndex: y });
                const cell = (color: number) => new Graphics().poly(cellPolygon(unit.row, unit.column))
                    .fill({ color, alpha: 0.12 }).stroke({ color, width: 3, alpha: 0.5 });
                const active = cell(unit.side === 'player' ? playerColor : activeColor);
                const target = cell(targetColor);
                highlights.addChild(active, target);
                const texture = new Texture({
                    source: textures[shipSheetUrl(unit.sprite)].source,
                    frame: new Rectangle(frame.x, frame.y, frame.width, frame.height),
                });
                frameTextures.push(texture);
                const sprite = new Sprite(texture);
                sprite.anchor.set(frame.anchor.x, frame.anchor.y);
                sprite.scale.set(scale);
                const gold = new Sprite(texture);
                gold.anchor.copyFrom(sprite.anchor);
                gold.scale.copyFrom(sprite.scale);
                gold.tint = 0xffb52e;
                gold.blendMode = 'add';
                gold.alpha = 0.65;
                vessel.addChild(sprite, gold);
                fleet.addChild(vessel);
                return { unit, vessel, sprite, gold, active, target };
            });

            float.current = (bobs, seconds) => {
                const intensity = seconds === null ? 0.65 : 0.5 + 0.45 * Math.cos(seconds * 2 * Math.PI / pulseSeconds);
                let moved = false;
                for (const { unit, sprite, gold } of vessels) {
                    if (gold.visible && gold.alpha !== intensity) {
                        gold.alpha = intensity;
                        moved = true;
                    }
                    const bob = bobs.get(unit.id) ?? 0;
                    if (sprite.y !== bob) {
                        sprite.y = bob;
                        gold.y = bob;
                        moved = true;
                    }
                }
                if (moved) app.render();
            };

            render.current = (state, chosen, choosing, flash, aim) => {
                const actor = state.queue[0];
                const actorSide = state.units.find((unit) => unit.id === actor)?.side;
                const targets = aim ?? plannedTargets(state, chosen);
                for (const { unit, vessel, sprite, gold, active, target } of vessels) {
                    const hit = flash.includes(unit.id);
                    sprite.tint = hit ? hitTint : 0xffffff;
                    const afloat = state.hp[unit.id] > 0;
                    vessel.visible = afloat;
                    active.visible = afloat && actor === unit.id;
                    gold.visible = active.visible && !hit && !state.outcome;
                    // While choosing, mark every ship that can be targeted.
                    target.visible = afloat && (targets.includes(unit.id) || (choosing && unit.side !== actorSide));
                }
                app.render();
            };
            host?.appendChild(app.canvas);
            const current = latest.current;
            render.current(current.battle, current.selected, current.selecting, current.flashing, current.aimed);
            setStatus('ready');
        }

        void load().catch(() => {
            if (!disposed) setStatus('failed');
        });
        return () => {
            disposed = true;
            render.current = null;
            float.current = null;
            if (initialized) app.destroy({ removeView: true }, { children: true });
            frameTextures.forEach((texture) => texture.destroy());
        };
    }, [fleetLayout]);

    const visibleFleet = fleetLayout.filter(({ unit }) => battle.hp[unit.id] > 0);
    const actor = battle.units.find((unit) => unit.id === battle.queue[0]);
    const selectable = selecting && actor ? visibleFleet.filter(({ unit }) => unit.side !== actor.side) : [];

    return (
        <div className="relative overflow-hidden bg-deep bg-cover bg-center" data-renderer={status} aria-busy={!loaded} style={{ aspectRatio: `${width} / ${height}`, backgroundImage: `url(${oceanUrl})` }}>
            <OceanBackground background={background} ships={status === 'loading' ? undefined : waterShips} scene={scene} onReady={() => setOceanReady(true)} onFrame={(bobs, seconds) => {
                float.current?.(bobs, seconds);
                rain.current?.(seconds);
            }} />
            <div className="absolute inset-0 [&>canvas]:block [&>canvas]:size-full" ref={mount} aria-hidden="true" />
            <RainLayer background={background} drawRef={rain} />
            {status === 'failed' && (
                <div className="absolute inset-0" aria-hidden="true">
                    {visibleFleet.map(({ unit, sheet, frame, scale, x, y }) => (
                        <div key={unit.id} className="absolute bg-no-repeat" style={{
                            filter: flashing.includes(unit.id) ? 'sepia(1) saturate(6) hue-rotate(-45deg)' : undefined,
                            left: `${x / width * 100}%`,
                            top: `${y / height * 100}%`,
                            width: `${frame.width * scale / width * 100}%`,
                            aspectRatio: `${frame.width} / ${frame.height}`,
                            transform: `translate(-${frame.anchor.x * 100}%, -${frame.anchor.y * 100}%)`,
                            backgroundImage: `url(${shipSheetUrl(unit.sprite)})`,
                            backgroundSize: `${sheet.width / frame.width * 100}% ${sheet.height / frame.height * 100}%`,
                            backgroundPosition: `${frame.x / (sheet.width - frame.width) * 100}% ${frame.y / (sheet.height - frame.height) * 100}%`,
                        }}>
                            {actor?.id === unit.id && !battle.outcome && !flashing.includes(unit.id) &&
                                <div className="absolute inset-0 mix-blend-screen brightness-125 saturate-200 sepia motion-safe:animate-pulse" style={{ background: 'inherit', animationDuration: `${pulseSeconds}s` }} />}
                        </div>
                    ))}
                </div>
            )}
            <VolleyLayer volleys={volleys} fleet={fleetLayout} scene={scene} reducedMotion={reducedMotion} />
            {visibleFleet.map(({ unit, frame, scale, x, y }) => {
                const spriteTop = y - frame.height * scale * frame.anchor.y;
                const spriteBottom = y + frame.height * scale * (1 - frame.anchor.y);
                const effects = battle.effects.filter((effect) => effect.unit === unit.id);
                return <Fragment key={unit.id}>
                    {effects.length > 0 && <ul aria-label={`Skill effects on ${unit.name}`}
                        className="pointer-events-none absolute grid -translate-x-1/2 justify-items-center gap-px text-[clamp(8px,.9vw,12px)] leading-[1.1] font-semibold whitespace-nowrap text-gold [text-shadow:0_1px_2px_var(--color-abyss),0_0_3px_var(--color-abyss)]"
                        style={{ left: `${x / width * 100}%`, top: `calc(${spriteBottom / height * 100}% + 2px)` }}>
                        {effects.map((effect) => <li key={effect.skillId} className={debuff(effect) ? 'text-enemy' : undefined}>{effect.name}{untilAttack(effect) ? '' : ` (${effect.turns})`}</li>)}
                    </ul>}
                    {unit.side === 'enemy' && <div
                        className="pointer-events-none absolute w-[clamp(58px,8vw,125px)] -translate-x-1/2 text-center text-[clamp(8px,1vw,13px)] leading-[1.1] whitespace-nowrap text-white"
                        style={{ left: `${x / width * 100}%`, bottom: `calc(${100 - spriteTop / height * 100}% + 2px)` }}>
                        {unit.flagship && <span className="block text-[max(8px,.8em)] tracking-wider text-gold uppercase [text-shadow:0_1px_2px_var(--color-abyss)]">Flagship</span>}
                        <ShipStatus battle={battle} unit={unit} />
                    </div>}
                </Fragment>;
            })}
            {selectable.map(({ unit, x, y }) => {
                const chosen = selected.includes(unit.id);
                const modifier = actor?.levelModifiers?.[unit.id];
                const top = `calc(${(y - 90) / height * 100}% + 9%)`;
                return <Fragment key={unit.id}>
                    <button type="button" aria-pressed={chosen} onClick={() => onSelect(unit.id)}
                        className={`absolute grid size-14 -translate-x-1/2 -translate-y-full cursor-pointer place-items-center rounded-full border-0 bg-transparent p-0 drop-shadow-[0_0_2px_var(--color-abyss)] max-[510px]:size-10 ${chosen ? 'text-enemy' : 'text-maroon-light opacity-60 hover:opacity-100'}`}
                        style={{ left: `${x / width * 100}%`, top }}
                        aria-label={`${chosen ? 'Deselect' : 'Target'} ${unit.name}${modifier ? `, ${modifierText(modifier)}` : ''}`}>
                        {chosen ? <LocateFixed className="size-10 max-[510px]:size-7" aria-hidden="true" /> : <Crosshair className="size-10 max-[510px]:size-7" aria-hidden="true" />}
                        {chosen && numbered && <span aria-hidden="true"
                            className="absolute bottom-full left-1/2 -translate-x-1/2 text-sm leading-none tabular-nums text-white [text-shadow:0_1px_2px_var(--color-abyss)] max-[510px]:text-xs">
                            {selected.indexOf(unit.id) + 1}
                        </span>}
                    </button>
                    {modifier && <span aria-hidden="true"
                        className={`pointer-events-none absolute flex -translate-x-1/2 items-center gap-0.5 rounded bg-deep/90 px-1 text-[clamp(8px,.9vw,12px)] leading-[1.3] font-semibold whitespace-nowrap ${modifier.accuracy > 0 ? 'text-success' : 'text-enemy'}`}
                        style={{ left: `${x / width * 100}%`, top }}>
                        {modifier.accuracy < 0 && <TriangleAlert className="size-[1.1em]" />} {modifierText(modifier)}
                    </span>}
                </Fragment>;
            })}
            {fadedHit !== lastSequence && battle.hits.map((hit, index) => {
                const impact = fleetLayout.find(({ unit }) => unit.id === hit.target);
                if (!impact) return null;
                // Stack repeated hits on the same ship.
                const stack = battle.hits.slice(0, index).filter((earlier) => earlier.target === hit.target).length;
                return <span key={hit.sequence} aria-hidden="true"
                    className={`pointer-events-none absolute animate-hit tabular-nums [text-shadow:0_1px_5px_var(--color-abyss),0_0_12px_var(--color-fire)] motion-reduce:-translate-x-1/2 motion-reduce:animate-hit-fade ${hit.missed || hit.status ? 'text-[clamp(.55rem,1.1vw,.9rem)] text-text' : hit.critical ? 'font-numeric text-[clamp(.75rem,1.9vw,1.5rem)] text-gold' : 'font-numeric text-[clamp(.65rem,1.5vw,1.2rem)] text-hit'}`}
                    style={{ left: `${impact.x / width * 100}%`, top: `${(impact.y - 65 - stack * 55) / height * 100}%` }}>
                    {hit.status === 'defend' ? 'Defend' : hit.status === 'wait' ? 'Wait' : hit.missed ? 'Miss' : `−${hit.damage}${hit.critical ? '!' : ''}`}
                </span>;
            })}
            {!loaded && (
                <div className="absolute inset-0 z-50 grid place-items-center bg-deep" role="status">
                    <Spinner className="size-12 border-4" />
                    <span className="sr-only">Loading battlefield</span>
                </div>
            )}
        </div>
    );
}

type BattleUnit = Battle['units'][number];

const debuff = (effect: Battle['effects'][number]) =>
    Object.entries(effect.modifiers).some(([key, value]) => key === 'damage-taken' ? (value ?? 0) > 0 : (value ?? 0) < 0);

function ShipStatus({ battle, unit }: { battle: Battle; unit: BattleUnit }) {
    const hp = battle.hp[unit.id];
    const enemy = unit.side === 'enemy';
    return <div className={hp > 0 ? undefined : 'opacity-50'}>
        <div className={`flex items-baseline gap-[1em] py-px group-first:pt-0 ${enemy ? 'justify-center' : 'justify-between'}`}>
            <span className={`${enemy ? 'shrink-0' : 'truncate text-left'} [text-shadow:0_1px_2px_var(--color-abyss)] ${battle.queue[0] === unit.id ? 'text-gold' : ''}`}>
                {unit.name}
                {enemy && unit.level !== undefined && <LevelBadge battle={battle} unit={unit} />}
            </span>
            {!enemy && <span className="shrink-0 [text-shadow:0_1px_2px_var(--color-abyss)]" aria-hidden="true">
                <span className="mr-[.4em] text-[max(8px,.8em)]">HP</span>
                <span className="inline-block min-w-[4ch] text-right font-numeric tabular-nums">{hp}</span>
            </span>}
        </div>
        <HullBar hp={hp} max={unit.stats.hullPoints} enemy={enemy} label={`${unit.name} hull points`} />
        {!enemy && <div className="flex flex-wrap gap-x-1 pt-px text-[max(8px,.85em)] [text-shadow:0_1px_2px_var(--color-abyss)]">
            <WeaponName className="text-left" name={unit.weapon.name} rarity={unit.weapon.rarity} enhancement={unit.weapon.enhancement} />
            <span className="ml-auto text-muted">{targetingLabel(unit.weapon)}</span>
        </div>}
    </div>;
}

export function FleetStatus({ battle, rows }: { battle: Battle; rows?: number }) {
    const ships = battle.units.filter((unit) => unit.side === 'player');
    const fleet = rows ? Array.from({ length: rows }, () => ships[0]) : ships;
    return <ul aria-label="Your fleet" className="grid w-64 shrink-0 content-start max-[510px]:w-44 grid-cols-[minmax(0,1fr)] divide-y divide-abyss/40 text-[clamp(10px,1vw,13px)] leading-[1.15] whitespace-nowrap text-white">
        {fleet.map((unit, index) => <li key={rows ? index : unit.id} className="group -mx-2.5 px-2.5 py-1 first:pt-0 last:pb-0 max-[510px]:-mx-1.5 max-[510px]:px-1.5"><ShipStatus battle={battle} unit={unit} /></li>)}
    </ul>;
}

function LevelBadge({ battle, unit }: { battle: Battle; unit: Unit }) {
    const level = unit.level;
    const modifiers = unit.levelModifiers ?? {};
    const targets = battle.units.filter((target) => modifiers[target.id]);
    const outranks = targets.some((target) => modifiers[target.id].accuracy > 0);
    const summary = targets.length ? targets.map((target) => {
        const modifier = modifiers[target.id];
        return <span key={target.id} className={`block ${modifier.accuracy > 0 ? 'text-success' : 'text-enemy'}`}>
            Attacking {target.name} (Lv {target.level}): {modifierText(modifier)}
        </span>;
    }) : null;
    return <Tooltip label={summary} className={summary ? 'pointer-events-auto inline' : 'inline'}>
        <span className={`ml-1 font-semibold ${summary ? 'cursor-help' : ''} ${outranks ? 'text-enemy' : 'text-muted'}`}>
            Lv {level}{summary && <span className="sr-only">. {summary}</span>}
        </span>
    </Tooltip>;
}
