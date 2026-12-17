import { Application, Assets, Container, Graphics, Rectangle, Sprite, Text, Texture } from 'pixi.js';
import { Fragment, useEffect, useMemo, useRef, useState } from 'react';
import { Crosshair, LocateFixed, TriangleAlert } from 'lucide-react';
import { Spinner } from '../../shared/imageLoading';
import { backgroundUrl } from './backgrounds';
import { OceanBackground, useReducedMotion } from './OceanBackground';
import { RainLayer } from './RainLayer';
import type { RainDraw } from './RainLayer';
import type { BackgroundId } from './backgrounds';
import { gridColumns, gridPoint, gridRows, levelGapSummary, penaltyText, plannedTargets, untilAttack } from './battle';
import type { Battle, Hit, Unit } from './battle';
import type { Volley } from './serverBattle';
import { VolleyLayer } from './VolleyLayer';
import { shipSheetUrl, shipSprites } from '../../shared/shipSprites';
import { waterShip } from './water';

// Square battlefield. gridOffsetY centers the formation (grid plus the tallest sprites) vertically.
const width = 1440;
const height = 1440;
const gridOffsetY = 410;
const scene = { width, height };
const hullNudge = 0.15;
// Keep at or below the sheet frame height (about 250 px); larger values blur the sprites.
const spriteHeight = { sloop: 175, brig: 200, frigate: 220, galleon: 250 };

const activeColor = 0xffd185;
const playerColor = 0x4fe3dc;
const targetColor = 0xff8371;
/** Tint applied to a ship sprite while it flashes from a hit. */
const hitTint = 0xff4a3d;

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
export function BattleScene({ battle, background, selecting, selected, onSelect, aimed, volleys = [], onReady }: Props) {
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
    const float = useRef<((bobs: ReadonlyMap<string, number>) => void) | null>(null);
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
            await app.init({ width, height, preference: 'webgl', backgroundAlpha: 0, autoStart: false });
            initialized = true;
            if (disposed) {
                app.destroy();
                return;
            }
            // Left loaded when the scene closes, so the next battle draws these sheets at once.
            const textures = await Assets.load<Texture>(assetUrls);
            if (disposed) return;
            if (showGrid) app.stage.addChild(gridLayer());

            const highlights = new Container();
            const fleet = new Container({ sortableChildren: true });
            app.stage.addChild(highlights, fleet);
            const vessels = fleetLayout.map(({ unit, x, y, frame, scale }) => {
                const vessel = new Container({ x, y, zIndex: y });
                const cell = (color: number) => new Graphics().poly(cellPolygon(unit.row, unit.column))
                    .fill({ color, alpha: 0.22 }).stroke({ color, width: 3, alpha: 0.9 });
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
                vessel.addChild(sprite);
                fleet.addChild(vessel);
                return { unit, vessel, sprite, active, target };
            });

            float.current = (bobs) => {
                let moved = false;
                for (const { unit, sprite } of vessels) {
                    const bob = bobs.get(unit.id) ?? 0;
                    if (sprite.y !== bob) {
                        sprite.y = bob;
                        moved = true;
                    }
                }
                if (moved) app.render();
            };

            render.current = (state, chosen, choosing, flash, aim) => {
                const actor = state.queue[0];
                const actorSide = state.units.find((unit) => unit.id === actor)?.side;
                const targets = aim ?? plannedTargets(state, chosen);
                for (const { unit, vessel, sprite, active, target } of vessels) {
                    sprite.tint = flash.includes(unit.id) ? hitTint : 0xffffff;
                    const afloat = state.hp[unit.id] > 0;
                    vessel.visible = afloat;
                    active.visible = afloat && actor === unit.id;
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
                float.current?.(bobs);
                rain.current?.(seconds);
            }} />
            <div className="absolute inset-0 [&>canvas]:block [&>canvas]:size-full" ref={mount} aria-hidden="true" />
            <RainLayer background={background} drawRef={rain} />
            {status === 'failed' && (
                <div className="absolute inset-0" aria-hidden="true">
                    {visibleFleet.map(({ unit, sheet, frame, scale, x, y }) => (
                        <div key={unit.id} className="absolute bg-no-repeat" style={{
                            left: `${x / width * 100}%`,
                            top: `${y / height * 100}%`,
                            width: `${frame.width * scale / width * 100}%`,
                            aspectRatio: `${frame.width} / ${frame.height}`,
                            transform: `translate(-${frame.anchor.x * 100}%, -${frame.anchor.y * 100}%)`,
                            backgroundImage: `url(${shipSheetUrl(unit.sprite)})`,
                            backgroundSize: `${sheet.width / frame.width * 100}% ${sheet.height / frame.height * 100}%`,
                            backgroundPosition: `${frame.x / (sheet.width - frame.width) * 100}% ${frame.y / (sheet.height - frame.height) * 100}%`,
                        }} />
                    ))}
                </div>
            )}
            <VolleyLayer volleys={volleys} fleet={fleetLayout} scene={scene} reducedMotion={reducedMotion} />
            {visibleFleet.map(({ unit, frame, scale, x, y }) => {
                const spriteTop = y - frame.height * scale * frame.anchor.y;
                const spriteBottom = y + frame.height * scale * (1 - frame.anchor.y);
                const hp = battle.hp[unit.id];
                const effects = battle.effects.filter((effect) => effect.unit === unit.id);
                return <Fragment key={unit.id}>
                    {effects.length > 0 && <ul aria-label={`Skill effects on ${unit.name}`}
                        className="pointer-events-none absolute grid -translate-x-1/2 justify-items-center gap-px text-[clamp(8px,.9vw,12px)] leading-[1.1] font-semibold whitespace-nowrap text-gold [text-shadow:0_1px_2px_var(--color-abyss),0_0_3px_var(--color-abyss)]"
                        style={{ left: `${x / width * 100}%`, top: `calc(${spriteBottom / height * 100}% + 2px)` }}>
                        {effects.map((effect) => <li key={effect.skillId}>{effect.name}{untilAttack(effect) ? '' : ` (${effect.turns})`}</li>)}
                    </ul>}
                    <div data-ship={unit.id}
                        className="pointer-events-none absolute min-w-[clamp(58px,8vw,125px)] -translate-x-1/2 text-center text-[clamp(8px,1vw,13px)] leading-[1.1] whitespace-nowrap text-white [text-shadow:0_1px_2px_var(--color-abyss),0_0_3px_var(--color-abyss)]"
                        style={{ left: `${x / width * 100}%`, bottom: `calc(${100 - spriteTop / height * 100}% + 2px)` }}>
                        {unit.flagship && <span className="block text-[max(8px,.8em)] font-bold tracking-wider text-gold uppercase">Flagship</span>}
                        <strong className={battle.queue[0] === unit.id ? 'text-gold' : undefined}>{unit.name}</strong>
                        {unit.level !== undefined && <LevelBadge level={unit.level} summary={levelGapSummary(battle, unit)} />}
                        <div className="mt-0.5 grid items-center *:col-start-1 *:row-start-1">
                            <HullBar hp={hp} max={unit.stats.hullPoints} enemy={unit.side === 'enemy'} label={`${unit.name} hull points`} />
                            <span className="z-10 text-[max(8px,.85em)] font-bold" aria-hidden="true">{hp} / {unit.stats.hullPoints}</span>
                        </div>
                    </div>
                </Fragment>;
            })}
            {selectable.map(({ unit, x, y }) => {
                const chosen = selected.includes(unit.id);
                const penalty = actor?.levelPenalties?.[unit.id];
                const top = `calc(${(y - 90) / height * 100}% + 9%)`;
                return <Fragment key={unit.id}>
                    <button type="button" aria-pressed={chosen} onClick={() => onSelect(unit.id)}
                        className={`absolute grid size-14 -translate-x-1/2 -translate-y-full cursor-pointer place-items-center rounded-full border-0 bg-transparent p-0 drop-shadow-[0_0_2px_var(--color-abyss)] max-[510px]:size-10 ${chosen ? 'text-enemy' : 'text-maroon-light opacity-60 hover:opacity-100'}`}
                        style={{ left: `${x / width * 100}%`, top }}
                        aria-label={`${chosen ? 'Deselect' : 'Target'} ${unit.name}${penalty ? `, ${penaltyText(penalty)}` : ''}`}>
                        {chosen ? <LocateFixed className="size-10 max-[510px]:size-7" aria-hidden="true" /> : <Crosshair className="size-10 max-[510px]:size-7" aria-hidden="true" />}
                    </button>
                    {penalty && <span aria-hidden="true"
                        className="pointer-events-none absolute flex -translate-x-1/2 items-center gap-0.5 rounded bg-deep/90 px-1 text-[clamp(8px,.9vw,12px)] leading-[1.3] font-semibold whitespace-nowrap text-enemy"
                        style={{ left: `${x / width * 100}%`, top }}>
                        <TriangleAlert className="size-[1.1em]" /> {penaltyText(penalty)}
                    </span>}
                </Fragment>;
            })}
            {fadedHit !== lastSequence && battle.hits.map((hit, index) => {
                const impact = fleetLayout.find(({ unit }) => unit.id === hit.target);
                if (!impact) return null;
                // Stack repeated hits on the same ship.
                const stack = battle.hits.slice(0, index).filter((earlier) => earlier.target === hit.target).length;
                return <span key={hit.sequence} aria-hidden="true"
                    className={`pointer-events-none absolute animate-hit font-numeric font-black [text-shadow:0_1px_5px_var(--color-abyss),0_0_12px_var(--color-fire)] motion-reduce:-translate-x-1/2 motion-reduce:animate-hit-fade ${hit.missed || hit.status ? 'text-[clamp(.65rem,1.4vw,1.1rem)] text-text' : hit.critical ? 'text-[clamp(.9rem,2.5vw,2rem)] text-gold' : 'text-[clamp(.75rem,2vw,1.6rem)] text-hit'}`}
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

/** Flat hull bar: a solid fill on a dark track, red for the opposing fleet. */
function HullBar({ hp, max, enemy, label }: { hp: number; max: number; enemy: boolean; label: string }) {
    const percent = max > 0 ? Math.min(100, Math.max(0, hp / max * 100)) : 0;

    return <div className="h-[clamp(6px,.6vw,9px)] w-full overflow-hidden bg-abyss/80" role="meter" aria-label={label}
        aria-valuemin={0} aria-valuemax={max} aria-valuenow={hp}>
        <div className={`h-full transition-[width] duration-300 bg-linear-to-b ${enemy
            ? 'from-hull-enemy to-[color-mix(in_srgb,var(--color-hull-enemy),black_45%)]'
            : 'from-hull-ally to-[color-mix(in_srgb,var(--color-hull-ally),black_45%)]'}`} style={{ width: `${percent}%` }} />
    </div>;
}

/** A ship's level. Hovering it lists the level-gap penalties on that ship's attacks. */
function LevelBadge({ level, summary }: { level: number; summary: string }) {
    return <span className={`ml-1 text-[max(8px,.85em)] font-semibold ${summary ? 'pointer-events-auto cursor-help text-enemy' : 'text-muted'}`}
        title={summary || undefined}>
        Lv {level}{summary && <span className="sr-only">. {summary}</span>}
    </span>;
}
