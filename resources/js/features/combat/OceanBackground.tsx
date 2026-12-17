import { useEffect, useRef, useState } from 'react';
import { backgroundUrl } from './backgrounds';
import type { BackgroundId } from './backgrounds';
import { lightningBackgrounds, lightningFlash, oceanBackgrounds, oceanPresets, rainPresets, vortexBackgrounds } from './ocean';
import { OceanRenderer, webglAvailable } from './oceanRenderer';
import { appearSeconds, bobOffset, sinkFadeSeconds, waterWeather } from './water';
import type { WaterShip } from './water';

/** Ambient motion does not need more; it halves the GPU work of a 60 Hz loop. */
const frameMs = 1000 / 30;
/** Keeps the drawing buffer small enough on large, dense screens. */
const maxBufferSize = 2048;

const loadedImages = new Map<string, Promise<HTMLImageElement>>();

/** Decoded once per page, so later battles on the same background start at once. */
function loadImage(url: string) {
    let image = loadedImages.get(url);
    if (!image) {
        image = new Promise<HTMLImageElement>((resolve, reject) => {
            const element = new Image();
            element.onload = () => resolve(element);
            element.onerror = reject;
            element.src = url;
        });
        image.catch(() => loadedImages.delete(url));
        loadedImages.set(url, image);
    }
    return image;
}

/** Waves are unwelcome motion for players who ask the system to reduce it. */
function useReducedMotion() {
    const [reduced, setReduced] = useState(() => window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    useEffect(() => {
        const query = window.matchMedia('(prefers-reduced-motion: reduce)');
        const update = () => setReduced(query.matches);
        query.addEventListener('change', update);
        return () => query.removeEventListener('change', update);
    }, []);
    return reduced;
}

interface Props {
    background: BackgroundId;
    /**
     * Ships whose wakes, ripples and foam to draw, in battlefield pixels. Read every frame; changes need no restart.
     * Pass them once the ships themselves are on screen: their water fades in from then.
     */
    ships?: readonly WaterShip[];
    /** Battlefield size the ships' positions refer to; it must have the same aspect ratio as the canvas. */
    scene?: { width: number; height: number };
    /**
     * Called on every drawn frame with each ship's whole-pixel bob and the animation's seconds, so other layers move in
     * step with the sea. seconds is null when the sea stops for good.
     */
    onFrame?: (bobs: ReadonlyMap<string, number>, seconds: number | null) => void;
}

/**
 * The battle background with its sea gently moving, drawn with WebGL. Fills its positioned parent like background-size: cover.
 * The parent should show the same image as a CSS background: it is what players see while this loads, when WebGL is
 * unavailable or lost, and when they prefer reduced motion.
 */
export function OceanBackground({ background, ships, scene, onFrame }: Props) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const shipsRef = useRef(ships);
    shipsRef.current = ships;
    const frameCallback = useRef(onFrame);
    frameCallback.current = onFrame;
    const sceneSize = scene ? `${scene.width}x${scene.height}` : '';
    const [visible, setVisible] = useState(false);
    const reducedMotion = useReducedMotion();

    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas || reducedMotion || !webglAvailable()) return;
        const { horizon, preset } = oceanBackgrounds[background];
        const motion = oceanPresets[preset];
        const weather = waterWeather[preset];
        const lightning = lightningBackgrounds[background];
        const water = scene ? { scene: { width: scene.width, height: scene.height }, weather } : null;
        // Reused every frame: nothing is allocated while the sea runs.
        const bobs = new Map<string, number>();
        const fades = new Map<string, number>();
        const wakeFrame = { time: 0, seconds: 0, ships: [] as readonly WaterShip[], bobs, fades };
        let renderer: OceanRenderer | null = null;
        let disposed = false;
        let frame = 0;
        let lastFrame = 0;
        // Animation time advances only while drawing, so pausing never makes the waves jump.
        let elapsed = 0;
        let onScreen = true;

        const time = () => {
            const seconds = elapsed / 1000 * motion.speed;
            // The pace surges and slackens but never runs backwards while irregularity stays below 1.
            const surge = Math.sin(seconds * 0.31) / 0.31 * 0.6 + Math.sin(seconds * 0.73) / 0.73 * 0.4;
            return seconds + motion.irregularity * surge;
        };

        /** Moves every ship's bob and sink fade to this moment; step is seconds since the last frame. */
        const advanceShips = (step: number) => {
            const current = shipsRef.current ?? [];
            const seconds = elapsed / 1000;
            for (const ship of current) {
                bobs.set(ship.id, bobOffset(ship, weather, seconds));
                // New ships' water fades in; a ship already sunk when first seen never gets any.
                const fade = fades.get(ship.id) ?? 0;
                fades.set(ship.id, ship.afloat ? Math.min(1, fade + step / appearSeconds) : Math.max(0, fade - step / sinkFadeSeconds));
            }
            // Forget ships that have left the scene.
            if (fades.size > current.length) {
                for (const id of fades.keys()) {
                    if (!current.some((ship) => ship.id === id)) {
                        fades.delete(id);
                        bobs.delete(id);
                    }
                }
            }
            wakeFrame.time = time();
            wakeFrame.seconds = seconds;
            wakeFrame.ships = current;
        };

        const drawFrame = (step: number) => {
            if (!renderer?.ready) return;
            advanceShips(step);
            renderer.draw(wakeFrame.time, water ? wakeFrame : undefined, lightning ? lightningFlash(lightning, wakeFrame.seconds) : 0, wakeFrame.seconds);
            frameCallback.current?.(bobs, wakeFrame.seconds);
        };

        const resize = () => {
            const ratio = Math.min(window.devicePixelRatio || 1, 2);
            const scale = Math.min(1, maxBufferSize / Math.max(canvas.clientWidth * ratio, canvas.clientHeight * ratio));
            renderer?.resize(Math.max(1, Math.round(canvas.clientWidth * ratio * scale)), Math.max(1, Math.round(canvas.clientHeight * ratio * scale)));
            drawFrame(0);
        };

        const tick = (now: number) => {
            frame = window.requestAnimationFrame(tick);
            const delta = now - lastFrame;
            if (delta < frameMs - 2) return;
            // Cap the step after a stall so the sea does not lurch forward.
            const step = Math.min(delta, 100);
            elapsed += step;
            lastFrame = now;
            drawFrame(step / 1000);
        };

        const running = () => frame !== 0;
        const start = () => {
            if (running() || !renderer?.ready || document.hidden || !onScreen) return;
            lastFrame = performance.now();
            frame = window.requestAnimationFrame(tick);
        };
        const stop = () => {
            window.cancelAnimationFrame(frame);
            frame = 0;
        };
        const updateVisibility = () => (document.hidden ? stop() : start());

        const resizeObserver = new ResizeObserver(resize);
        const intersectionObserver = new IntersectionObserver(([entry]) => {
            onScreen = entry.isIntersecting;
            if (onScreen) start();
            else stop();
        });

        void loadImage(backgroundUrl(background)).then((image) => {
            if (disposed) return;
            renderer = new OceanRenderer(canvas, image, motion, horizon, rainPresets[preset]?.splashes ?? 0, lightning ?? null, vortexBackgrounds[background] ?? null, water, (lost) => {
                setVisible(!lost);
                if (lost) stop();
                else start();
            });
            resize();
            setVisible(true);
            resizeObserver.observe(canvas);
            intersectionObserver.observe(canvas);
            document.addEventListener('visibilitychange', updateVisibility);
            start();
        }).catch(() => {
            // The CSS background behind the canvas stays in view.
            renderer?.destroy();
            renderer = null;
        });

        return () => {
            disposed = true;
            stop();
            resizeObserver.disconnect();
            intersectionObserver.disconnect();
            document.removeEventListener('visibilitychange', updateVisibility);
            renderer?.destroy();
            setVisible(false);
            // Ships settle back onto their logical positions.
            bobs.clear();
            frameCallback.current?.(bobs, null);
        };
        // scene is compared by value, through sceneSize.
    }, [background, reducedMotion, sceneSize]);

    // A fresh canvas per background: a context released with loseContext cannot be used again.
    return <canvas key={`${background}-${reducedMotion}`} ref={canvasRef} aria-hidden="true"
        className={`pointer-events-none absolute inset-0 block size-full ${visible ? 'opacity-100' : 'opacity-0'}`} />;
}
