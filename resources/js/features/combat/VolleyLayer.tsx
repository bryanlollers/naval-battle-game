import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import type { ShipLayout } from './BattleScene';
import { impactDelayMs } from './serverBattle';
import type { Volley } from './serverBattle';

interface Point { x: number; y: number }

function hull({ frame, scale, x, y }: ShipLayout) {
    const w = frame.width * scale;
    const h = frame.height * scale;
    return { x, y, w, h, waterline: y + h * 0.08 };
}

function toward(from: Point, to: Point): Point {
    const dx = to.x - from.x;
    const dy = to.y - from.y;
    const length = Math.hypot(dx, dy) || 1;
    return { x: dx / length, y: dy / length };
}

export function VolleyLayer({ volleys, fleet, scene, reducedMotion }: {
    volleys: Volley[];
    fleet: ShipLayout[];
    scene: { width: number; height: number };
    reducedMotion: boolean;
}) {
    const byId = (id: string) => fleet.find(({ unit }) => unit.id === id);

    return <svg className="pointer-events-none absolute inset-0 size-full overflow-visible" viewBox={`0 0 ${scene.width} ${scene.height}`} aria-hidden="true">
        {volleys.map((volley) => {
            const attacker = byId(volley.attacker);
            if (!attacker) return null;
            const source = hull(attacker);
            const firstTarget = volley.shots.map((shot) => byId(shot.target)).find((ship) => ship !== undefined);
            const facing = firstTarget ? toward(source, hull(firstTarget)) : { x: 0, y: attacker.unit.side === 'player' ? -1 : 1 };
            const muzzle = { x: source.x + facing.x * source.w * 0.3, y: source.y + facing.y * source.h * 0.2 };

            return <g key={volley.sequence}>
                <MuzzleBlast at={muzzle} angle={Math.atan2(facing.y, facing.x)} reducedMotion={reducedMotion} />
                {volley.shots.map((shot, index) => {
                    const ship = byId(shot.target);
                    if (!ship) return null;
                    const target = hull(ship);
                    const from = toward(target, source);
                    const miss = shot.result === 'miss';
                    const side = index % 2 === 0 ? -1 : 1;
                    const landing = miss
                        ? { x: target.x + side * target.w * 0.42, y: target.waterline }
                        : { x: target.x + from.x * target.w * 0.14, y: target.y + from.y * target.h * 0.1 };
                    const departs = Math.max(0, shot.delay - impactDelayMs);
                    return <g key={shot.sequence}>
                        {!reducedMotion && <Cannonball from={muzzle} to={landing} delay={departs} duration={shot.delay - departs} />}
                        {miss
                            ? <Splash at={landing} delay={shot.delay} reducedMotion={reducedMotion} />
                            : <Burst at={landing} delay={shot.delay} reducedMotion={reducedMotion} large={shot.result === 'destroyed'} />}
                    </g>;
                })}
            </g>;
        })}
    </svg>;
}

function Animated({ frames, duration, delay = 0, easing = 'ease-out', hidden = false, children, ...rest }: {
    frames: Keyframe[];
    duration: number;
    delay?: number;
    easing?: string;
    hidden?: boolean;
    opacity?: number;
    children: ReactNode;
}) {
    const ref = useRef<SVGGElement>(null);
    useEffect(() => {
        const animation = ref.current?.animate?.(frames, { duration, delay, easing, fill: hidden ? 'forwards' : 'both' });
        return () => animation?.cancel();
    }, []);
    return <g ref={ref} style={hidden ? { opacity: 0 } : undefined} {...rest}>{children}</g>;
}

const fade = (peak = 1): Keyframe[] => [{ opacity: peak }, { opacity: 0 }];

function MuzzleBlast({ at, angle, reducedMotion }: { at: Point; angle: number; reducedMotion: boolean }) {
    const grow: Keyframe[] = reducedMotion ? fade() : [{ opacity: 1, transform: 'scale(.3)' }, { opacity: 0, transform: 'scale(1.4)' }];
    return <g transform={`translate(${at.x} ${at.y}) rotate(${angle * 180 / Math.PI})`}>
        <Animated frames={reducedMotion ? fade(0.7) : [{ opacity: 0.8, transform: 'translateX(0px) scale(.5)' }, { opacity: 0, transform: 'translateX(28px) scale(1.6)' }]} duration={650}>
            <circle cx={22} r={20} style={{ fill: 'var(--color-muted)' }} />
        </Animated>
        <Animated frames={grow} duration={reducedMotion ? 300 : 240}>
            <ellipse cx={18} rx={26} ry={13} style={{ fill: 'var(--color-fire)' }} />
            <ellipse cx={12} rx={14} ry={7} style={{ fill: 'var(--color-hit)' }} />
        </Animated>
    </g>;
}

function Cannonball({ from, to, delay, duration }: { from: Point; to: Point; delay: number; duration: number }) {
    const rise = Math.min(160, Math.max(40, Math.hypot(to.x - from.x, to.y - from.y) * 0.22));
    const travel: Keyframe[] = [
        { transform: `translate(${from.x}px, ${from.y}px)` },
        { transform: `translate(${to.x}px, ${to.y}px)` },
    ];
    const arc: Keyframe[] = [
        { transform: 'translateY(0px)', opacity: 0, easing: 'ease-out' },
        { transform: `translateY(${-rise * 0.36}px)`, opacity: 1, offset: 0.1, easing: 'ease-out' },
        { transform: `translateY(${-rise}px)`, opacity: 1, offset: 0.5, easing: 'ease-in' },
        { transform: 'translateY(0px)', opacity: 1, offset: 0.97 },
        { transform: 'translateY(0px)', opacity: 0 },
    ];
    return <>
        {[3, 2, 1, 0].map((behind) => (
            <Animated key={behind} frames={travel} duration={duration} delay={delay + behind * 22} easing="linear" opacity={1 - behind * 0.24}>
                <Animated frames={arc} duration={duration} delay={delay + behind * 22} easing="linear">
                    <circle r={9 - behind * 1.6} style={{ fill: behind === 0 ? 'var(--color-abyss)' : 'var(--color-muted)' }}
                        stroke={behind === 0 ? 'var(--color-line)' : undefined} />
                </Animated>
            </Animated>
        ))}
    </>;
}

function Burst({ at, delay, large, reducedMotion }: { at: Point; delay: number; large: boolean; reducedMotion: boolean }) {
    const size = large ? 1.5 : 1;
    const grow: Keyframe[] = reducedMotion ? fade() : [{ opacity: 1, transform: 'scale(.2)' }, { opacity: 1, transform: 'scale(1)', offset: 0.35 }, { opacity: 0, transform: 'scale(1.25)' }];
    return <g transform={`translate(${at.x} ${at.y}) scale(${size})`}>
        <Animated frames={grow} duration={reducedMotion ? 320 : 420} delay={delay} hidden>
            {!reducedMotion && [0, 45, 90, 135, 180, 225, 270, 315].map((angle, index) => (
                <path key={angle} d={`M 14 -2.5 L ${index % 2 === 0 ? 58 : 46} 0 L 14 2.5 Z`} transform={`rotate(${angle + 20})`} style={{ fill: 'var(--color-gold-light)' }} />
            ))}
            <path d={spikes(12, 38, 16)} style={{ fill: 'var(--color-fire)' }} opacity={0.8} />
            <path d={spikes(10, 20, 8, 18)} style={{ fill: 'var(--color-hit)' }} />
        </Animated>
    </g>;
}

function spikes(points: number, outer: number, inner: number, offset = 0) {
    const corners = Array.from({ length: points * 2 }, (_, index) => {
        const radius = index % 2 === 0 ? outer * (index % 4 === 0 ? 1 : 0.78) : inner;
        const angle = (index * Math.PI) / points + (offset * Math.PI) / 180;
        return `${(Math.cos(angle) * radius).toFixed(1)} ${(Math.sin(angle) * radius).toFixed(1)}`;
    });
    return `M ${corners.join(' L ')} Z`;
}

function Splash({ at, delay, reducedMotion }: { at: Point; delay: number; reducedMotion: boolean }) {
    const style = { fill: 'none', stroke: 'var(--color-spray)' };
    return <g transform={`translate(${at.x} ${at.y})`}>
        <Animated frames={reducedMotion ? fade(0.8) : [{ opacity: 0.9, transform: 'scale(.25)' }, { opacity: 0, transform: 'scale(1.3)' }]} duration={reducedMotion ? 360 : 600} delay={delay} hidden>
            <ellipse rx={34} ry={11} strokeWidth={4} style={style} />
        </Animated>
        <Animated frames={reducedMotion ? fade(0.8) : [{ opacity: 0.9, transform: 'scaleY(.1)' }, { opacity: 0.9, transform: 'scaleY(1)', offset: 0.4 }, { opacity: 0, transform: 'scaleY(.6)' }]}
            duration={reducedMotion ? 360 : 560} delay={delay} hidden>
            <path d="M -12 0 Q -8 -40 -2 -62 Q 2 -40 4 -30 Q 8 -50 13 -44 Q 12 -18 12 0 Z" style={{ fill: 'var(--color-spray)' }} opacity={0.85} />
        </Animated>
    </g>;
}
