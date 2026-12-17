import { useEffect, useRef } from 'react';
import type { RefObject } from 'react';
import type { BackgroundId } from './backgrounds';
import { oceanBackgrounds, rainPresets } from './ocean';

const bufferSize = 480;
const sceneSize = 1440;
const streakColor = [200, 220, 240] as const;

export type RainDraw = (seconds: number | null) => void;

interface Props {
    background: BackgroundId;
    drawRef: RefObject<RainDraw | null>;
}

export function RainLayer({ background, drawRef }: Props) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const rain = rainPresets[oceanBackgrounds[background].preset];

    useEffect(() => {
        const context = canvasRef.current?.getContext('2d');
        if (!rain || !context) return;
        const random = new Float32Array(rain.streaks * 4);
        for (let index = 0; index < random.length; index++) random[index] = Math.random();
        const styles = Array.from({ length: rain.streaks }, (_, streak) =>
            `rgba(${streakColor.join(',')},${rain.opacity * (0.5 + 0.5 * random[streak * 4 + 3])})`);
        const scale = bufferSize / sceneSize;
        const lean = Math.tan(rain.angle * Math.PI / 180);
        const [shortest, longest] = rain.length;
        const fall = bufferSize + longest * scale * 2;

        drawRef.current = (seconds) => {
            context.clearRect(0, 0, bufferSize, bufferSize);
            if (seconds === null) return;
            for (let streak = 0; streak < rain.streaks; streak++) {
                const start = random[streak * 4];
                const phase = random[streak * 4 + 1];
                const pace = random[streak * 4 + 2];
                const size = random[streak * 4 + 3];
                const length = (shortest + (longest - shortest) * size) * scale;
                const y = (phase * fall + seconds * rain.speed * scale * (0.8 + 0.4 * pace)) % fall - longest * scale;
                const x = (((start * bufferSize - y * lean) % bufferSize) + bufferSize) % bufferSize;
                context.fillStyle = styles[streak];
                for (let step = 0; step < length; step++) {
                    context.fillRect(Math.round(x + step * lean), Math.round(y - step), 1, 1);
                }
            }
        };
        return () => {
            drawRef.current = null;
        };
    }, [rain, drawRef]);

    if (!rain) return null;
    return <canvas ref={canvasRef} width={bufferSize} height={bufferSize} aria-hidden="true"
        className="pointer-events-none absolute inset-0 block size-full [image-rendering:pixelated]" />;
}
