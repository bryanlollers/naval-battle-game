import type { Lightning, OceanMotion, Vortex } from './ocean';
import { linkProgram, WakeLayer } from './wakeLayer';
import type { WakeFrame } from './wakeLayer';
import type { WaterWeather } from './water';

const vertexSource = `
attribute vec2 aPosition;
varying vec2 vUv;
void main() {
    // Texture space has y pointing down, like the image.
    vUv = vec2(aPosition.x * 0.5 + 0.5, 0.5 - aPosition.y * 0.5);
    gl_Position = vec4(aPosition, 0.0, 1.0);
}`;

const fragmentSource = `
#ifdef GL_FRAGMENT_PRECISION_HIGH
precision highp float;
#else
precision mediump float;
#endif
uniform sampler2D uImage;
uniform vec2 uCoverScale;
uniform vec2 uCoverOffset;
uniform vec2 uTexel;
uniform float uHorizon;
uniform float uTime;
uniform float uAmplitude;
uniform float uFrequency;
uniform float uHighlight;
// Rain splashes on the sea: 0 for none.
uniform float uSplash;
// Lightning: 0 when the background has none. uBolt is the bolt's box (left, top, right, bottom) in image space.
uniform float uLightning;
uniform vec4 uBolt;
uniform float uBoltThreshold;
uniform vec2 uGlow;
uniform vec2 uStrike;
uniform float uRest;
uniform float uFlash;
// A whirl in the sky: 0 when the background has none.
uniform float uVortex;
uniform vec2 uVortexCenter;
uniform vec2 uVortexRadius;
uniform float uVortexSpin;
uniform float uVortexPull;
uniform float uVortexCycle;
uniform float uSeconds;
uniform vec2 uDir1;
uniform vec2 uDir2;
uniform vec2 uDir3;
varying vec2 vUv;

float luma(vec3 color) { return dot(color, vec3(0.299, 0.587, 0.114)); }

float hash(vec2 p) { return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453); }

/** Where to sample for a sky pixel inside the whirl, phase seconds into one blending cycle. */
vec2 whirled(vec2 uv, float phase) {
    vec2 offset = (uv - uVortexCenter) / uVortexRadius;
    float reach = length(offset);
    // Fastest at the eye, still at the rim, so the clouds around the whirl never move.
    float weight = pow(1.0 - smoothstep(0.0, 1.0, reach), 1.5);
    float angle = uVortexSpin * phase * weight * (1.0 + 1.5 * (1.0 - smoothstep(0.0, 0.35, reach)));
    float c = cos(angle);
    float s = sin(angle);
    offset = mat2(c, s, -s, c) * offset;
    // Sampling further out pulls the clouds in toward the eye.
    offset *= 1.0 + uVortexPull * phase / uVortexCycle * weight;
    vec2 sampled = uVortexCenter + offset * uVortexRadius;
    sampled.y = min(sampled.y, uHorizon - 2.0 * uTexel.y);
    return sampled;
}

/** The painted sky at uv, spinning where the background has a whirl. */
vec3 skyImage(vec2 uv) {
    if (uVortex <= 0.0) return texture2D(uImage, uv).rgb;
    // Two copies of the spin, half a cycle apart, each faded out as it restarts: the whirl turns forever without
    // winding the clouds into rings.
    float first = fract(uSeconds / uVortexCycle);
    float second = fract(uSeconds / uVortexCycle + 0.5);
    vec3 a = texture2D(uImage, whirled(uv, first * uVortexCycle)).rgb;
    vec3 b = texture2D(uImage, whirled(uv, second * uVortexCycle)).rgb;
    float blend = abs(first * 2.0 - 1.0);
    return mix(a, b, blend);
}

/** The sky at uv with the painted bolt dimmed between strikes, and the bolt, its clouds and the air lit by a flash. */
vec3 sky(vec2 uv, vec3 color) {
    if (uLightning <= 0.0) return color;
    vec2 inBox = step(uBolt.xy, uv) * step(uv, uBolt.zw);
    float bolt = inBox.x * inBox.y * smoothstep(uBoltThreshold, uBoltThreshold + 0.12, luma(color));
    // The cloud behind the bolt: the darker of the pixels a few texels to either side.
    vec3 left = texture2D(uImage, uv - vec2(6.0 * uTexel.x, 0.0)).rgb;
    vec3 right = texture2D(uImage, uv + vec2(6.0 * uTexel.x, 0.0)).rgb;
    vec3 cloud = luma(left) < luma(right) ? left : right;
    color = mix(color, cloud, bolt * uRest * (1.0 - uFlash));
    color += vec3(0.85, 0.8, 1.0) * bolt * uFlash * 0.6;
    // Clouds near the bolt light up, and the whole sky a little.
    float near = exp(-pow(length((uv - uGlow) * vec2(1.0, 1.6)) / 0.16, 2.0));
    color += color * uFlash * (0.15 + 0.9 * near);
    return color;
}

/** Brightness of rain rings at a point on the sea plane: one ring per cell, each on its own rhythm. */
float splashes(vec2 plane, float time) {
    vec2 cells = vec2(plane.x * 40.0, plane.y * 40.0);
    vec2 cell = floor(cells);
    float seed = hash(cell);
    float cycle = time * 0.9 + seed * 7.0;
    float turn = floor(cycle);
    float age = fract(cycle);
    // Only some cells splash each round, and never in the same spot twice running.
    if (hash(cell + turn * 1.37) > 0.3 * uSplash) return 0.0;
    vec2 center = 0.5 + (vec2(hash(cell + turn), hash(cell - turn)) - 0.5) * 0.5;
    float fromCenter = length(fract(cells) - center);
    float ring = 1.0 - smoothstep(0.03, 0.07, abs(fromCenter - age * 0.32));
    return ring * (1.0 - age);
}

void main() {
    // Map the canvas onto the image the way background-size: cover does.
    vec2 uv = vUv * uCoverScale + uCoverOffset;
    float depth = (uv.y - uHorizon) / (1.0 - uHorizon);
    if (depth <= 0.0) {
        gl_FragColor = vec4(sky(uv, skyImage(uv)), 1.0);
        return;
    }
    depth = min(depth, 1.0);

    // Lay the waves out on the sea plane, so they bunch up and shrink toward the horizon.
    float distance = 1.0 / (depth + 0.08);
    vec2 plane = vec2((uv.x - 0.5) * distance, distance) * uFrequency;
    float phase1 = dot(plane, uDir1) * 5.0 - uTime * 1.0;
    float phase2 = dot(plane, uDir2) * 8.3 - uTime * 1.31;
    float phase3 = dot(plane, uDir3) * 13.7 - uTime * 1.83;
    float swell = 0.55 * sin(phase1) + 0.3 * sin(phase2) + 0.15 * sin(phase3);
    float sway = 0.55 * cos(phase1) * uDir1.x + 0.3 * cos(phase2) * uDir2.x + 0.15 * cos(phase3) * uDir3.x;

    // Strongest in the foreground, fading to nothing at the horizon.
    float strength = uAmplitude * depth * smoothstep(0.0, 0.05, depth);
    vec2 sampleUv = uv + vec2(sway * 0.6, swell) * strength;
    sampleUv.y = max(sampleUv.y, uHorizon + uTexel.y);
    vec3 color = texture2D(uImage, sampleUv).rgb;

    // Crests are pixels brighter than the water just below them; let light travel along them.
    float crest = luma(color) - luma(texture2D(uImage, sampleUv + vec2(0.0, 2.0 * uTexel.y)).rgb);
    float mask = smoothstep(0.03, 0.14, crest);
    float glint = pow(max(0.0, sin(dot(plane, uDir2) * 2.3 + sin(dot(plane, uDir3) * 1.7) - uTime * 0.7)), 6.0);
    color += color * mask * glint * uHighlight * 0.7 * smoothstep(0.0, 0.12, depth);

    // A flash lights the sea: most under the strike, fading toward the viewer.
    if (uLightning > 0.0) {
        float under = exp(-pow((uv.x - uStrike.x) / 0.12, 2.0)) * (1.0 - depth * 0.7);
        color += color * uFlash * (0.12 + 0.6 * under) + vec3(0.6, 0.55, 0.8) * mask * uFlash * under * 0.5;
    }

    if (uSplash > 0.0) {
        float splash = splashes(plane, uTime) * smoothstep(0.02, 0.15, depth);
        color = mix(color, vec3(0.72, 0.82, 0.92), splash * 0.45);
    }

    gl_FragColor = vec4(color, 1.0);
}`;

const uniformNames = ['uImage', 'uCoverScale', 'uCoverOffset', 'uTexel', 'uHorizon', 'uTime', 'uAmplitude', 'uFrequency', 'uHighlight', 'uDir1', 'uDir2', 'uDir3', 'uSplash',
    'uLightning', 'uBolt', 'uBoltThreshold', 'uGlow', 'uStrike', 'uRest', 'uFlash',
    'uVortex', 'uVortexCenter', 'uVortexRadius', 'uVortexSpin', 'uVortexPull', 'uVortexCycle', 'uSeconds'] as const;
type Uniforms = Record<(typeof uniformNames)[number], WebGLUniformLocation | null>;

interface Resources {
    program: WebGLProgram;
    buffer: WebGLBuffer;
    texture: WebGLTexture;
    uniforms: Uniforms;
    wakes: WakeLayer | null;
}

/** Ships' water, drawn over the sea in the battlefield's coordinates. */
export interface WaterSettings {
    scene: { width: number; height: number };
    weather: WaterWeather;
}

let webglSupport: boolean | null = null;

/** True when the browser can create a WebGL context at all. Probed once; the probe's context is released at once. */
export function webglAvailable() {
    if (webglSupport === null) {
        try {
            const probe = document.createElement('canvas').getContext('webgl');
            probe?.getExtension('WEBGL_lose_context')?.loseContext();
            webglSupport = probe !== null;
        } catch {
            webglSupport = false;
        }
    }
    return webglSupport;
}

/**
 * Draws a still background image with its sea animated by a fragment shader. Only pixels below the horizon move.
 * Survives WebGL context loss: draw() does nothing while the context is lost and resources are rebuilt on restore.
 */
export class OceanRenderer {
    private readonly gl: WebGLRenderingContext;
    private resources: Resources | null = null;
    private lost = false;

    constructor(private readonly canvas: HTMLCanvasElement, private readonly image: HTMLImageElement,
        private readonly motion: OceanMotion, private readonly horizon: number, private readonly splash: number, private readonly lightning: Lightning | null, private readonly vortex: Vortex | null, private readonly water: WaterSettings | null, private readonly onLostChange: (lost: boolean) => void) {
        const gl = canvas.getContext('webgl', { alpha: false, antialias: false, depth: false, stencil: false, powerPreference: 'low-power' });
        if (!gl) throw new Error('WebGL is unavailable.');
        this.gl = gl;
        canvas.addEventListener('webglcontextlost', this.handleLost);
        canvas.addEventListener('webglcontextrestored', this.handleRestored);
        this.resources = this.build();
    }

    get ready() {
        return !this.lost && this.resources !== null;
    }

    /** Sets the drawing buffer size in device pixels. */
    resize(width: number, height: number) {
        if (this.canvas.width === width && this.canvas.height === height) return;
        this.canvas.width = width;
        this.canvas.height = height;
    }

    /** Draws one frame. time is seconds of animation, already scaled by the preset speed. */
    /** flash is the lightning's brightness this frame, 0 to 1. */
    draw(time: number, wakes?: WakeFrame, flash = 0, seconds = 0) {
        const { gl, resources } = this;
        if (this.lost || !resources) return;
        const { uniforms } = resources;
        const { width, height } = this.canvas;
        gl.viewport(0, 0, width, height);
        // background-size: cover, centred.
        const scale = Math.max(width / this.image.naturalWidth, height / this.image.naturalHeight);
        const visibleX = width / (this.image.naturalWidth * scale);
        const visibleY = height / (this.image.naturalHeight * scale);
        gl.useProgram(resources.program);
        gl.uniform2f(uniforms.uCoverScale, visibleX, visibleY);
        gl.uniform2f(uniforms.uCoverOffset, (1 - visibleX) / 2, (1 - visibleY) / 2);
        gl.uniform1f(uniforms.uTime, time);
        gl.uniform1f(uniforms.uFlash, flash);
        gl.uniform1f(uniforms.uSeconds, seconds);
        gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
        if (wakes && resources.wakes) {
            resources.wakes.draw(wakes, { scaleX: visibleX, scaleY: visibleY, offsetX: (1 - visibleX) / 2, offsetY: (1 - visibleY) / 2 });
        }
    }

    destroy() {
        this.canvas.removeEventListener('webglcontextlost', this.handleLost);
        this.canvas.removeEventListener('webglcontextrestored', this.handleRestored);
        this.release();
        // Hand the context back now rather than waiting for garbage collection.
        this.gl.getExtension('WEBGL_lose_context')?.loseContext();
    }

    private readonly handleLost = (event: Event) => {
        event.preventDefault();
        this.lost = true;
        this.resources = null;
        this.onLostChange(true);
    };

    private readonly handleRestored = () => {
        this.lost = false;
        try {
            this.resources = this.build();
            this.onLostChange(false);
        } catch {
            this.resources = null;
        }
    };

    private build(): Resources {
        const { gl, image, motion, horizon } = this;
        const program = linkProgram(gl, vertexSource, fragmentSource);
        gl.useProgram(program);

        const buffer = gl.createBuffer();
        gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), gl.STATIC_DRAW);
        // Both programs bind aPosition to 0 and draw this same quad.
        gl.enableVertexAttribArray(0);
        gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);

        const texture = gl.createTexture();
        gl.activeTexture(gl.TEXTURE0);
        gl.bindTexture(gl.TEXTURE_2D, texture);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, image);
        // Non-power-of-two images need clamping and no mipmaps in WebGL 1.
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);

        const uniforms = Object.fromEntries(uniformNames.map((name) => [name, gl.getUniformLocation(program, name)])) as Uniforms;
        const direction = (degrees: number) => {
            // 0° rolls toward the viewer: increasing distance means later phase, so waves travel down the screen.
            const radians = degrees * Math.PI / 180;
            return [Math.sin(radians), -Math.cos(radians)] as const;
        };
        gl.uniform1i(uniforms.uImage, 0);
        gl.uniform2f(uniforms.uTexel, 1 / image.naturalWidth, 1 / image.naturalHeight);
        gl.uniform1f(uniforms.uHorizon, horizon);
        gl.uniform1f(uniforms.uAmplitude, motion.amplitude);
        gl.uniform1f(uniforms.uFrequency, motion.frequency);
        gl.uniform1f(uniforms.uHighlight, motion.highlight);
        gl.uniform1f(uniforms.uSplash, this.splash);
        const { lightning, vortex } = this;
        gl.uniform1f(uniforms.uVortex, vortex ? 1 : 0);
        if (vortex) {
            gl.uniform2f(uniforms.uVortexCenter, ...vortex.center);
            gl.uniform2f(uniforms.uVortexRadius, ...vortex.radius);
            gl.uniform1f(uniforms.uVortexSpin, vortex.spin);
            gl.uniform1f(uniforms.uVortexPull, vortex.pull);
            gl.uniform1f(uniforms.uVortexCycle, vortex.cycle);
        }
        gl.uniform1f(uniforms.uLightning, lightning ? 1 : 0);
        if (lightning) {
            gl.uniform4f(uniforms.uBolt, ...lightning.bolt);
            gl.uniform1f(uniforms.uBoltThreshold, lightning.threshold);
            gl.uniform2f(uniforms.uGlow, ...lightning.glow);
            gl.uniform2f(uniforms.uStrike, ...lightning.strike);
            gl.uniform1f(uniforms.uRest, lightning.rest);
        }
        gl.uniform2f(uniforms.uDir1, ...direction(motion.direction));
        gl.uniform2f(uniforms.uDir2, ...direction(motion.direction + 35));
        gl.uniform2f(uniforms.uDir3, ...direction(motion.direction - 50));
        let wakes: WakeLayer | null = null;
        if (this.water) {
            try {
                wakes = new WakeLayer(gl, this.water.scene, this.water.weather, direction(motion.direction));
            } catch {
                // The sea still moves without ship wakes.
            }
        }
        return { program, buffer, texture, uniforms, wakes };
    }

    private release() {
        const { gl, resources } = this;
        if (!resources || this.lost) return;
        resources.wakes?.destroy();
        gl.deleteTexture(resources.texture);
        gl.deleteBuffer(resources.buffer);
        gl.deleteProgram(resources.program);
        this.resources = null;
    }
}
