import { facings, foamPixel, foamShades, sinkRingFlatten, waterProfiles } from './water';
import type { WaterShip, WaterWeather } from './water';

/**
 * One quad per ship, laid along the hull: x runs stern to bow, y across the beam. The quad only covers the wake, the
 * ripples and the bow wave, so no pixel far from a ship runs this shader.
 */
const vertexSource = `
attribute vec2 aPosition;
uniform vec2 uScene;
uniform vec2 uCenter;
uniform vec2 uAxis;
uniform vec2 uBeam;
uniform vec4 uBounds;
varying vec2 vScene;
void main() {
    vec2 corner = aPosition * 0.5 + 0.5;
    vec2 local = vec2(mix(uBounds.x, uBounds.y, corner.x), mix(uBounds.z, uBounds.w, corner.y));
    vScene = uCenter + local.x * uAxis + local.y * uBeam;
    gl_Position = vec4(vScene.x / uScene.x * 2.0 - 1.0, 1.0 - vScene.y / uScene.y * 2.0, 0.0, 1.0);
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
uniform vec2 uScene;
uniform float uPixel;
uniform float uShades;
uniform float uTime;
uniform float uSeconds;
uniform vec2 uSwell;
uniform vec2 uCenter;
uniform mat2 uToLocal;
uniform vec2 uAxis;
uniform vec2 uBeam;
uniform float uForeshortening;
// stern, bow, half-beam (on the sea plane)
uniform vec3 uHull;
// length, starting half-width, tan(spread), opacity
uniform vec4 uWake;
// drift speed, foam opacity, foam intensity, dissolve speed
uniform vec4 uFoam;
// amplitude, frequency, radius
uniform vec3 uRipple;
uniform float uFade;
// 0 while afloat; after sinking, runs from just above 0 to 1 as the rings spread and fade.
uniform float uSink;
// Radius the rings reach, on the sea plane.
uniform float uSinkRadius;
// Height over width of a ring on screen, matching the placement grid's isometric cells.
uniform float uSinkFlatten;
uniform float uSeed;
varying vec2 vScene;

float hash(vec2 p) { return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453); }

float noise(vec2 p) {
    vec2 i = floor(p);
    vec2 f = fract(p);
    vec2 u = f * f * (3.0 - 2.0 * f);
    return mix(mix(hash(i), hash(i + vec2(1.0, 0.0)), u.x), mix(hash(i + vec2(0.0, 1.0)), hash(i + vec2(1.0, 1.0)), u.x), u.y);
}

float fbm(vec2 p) { return 0.55 * noise(p) + 0.3 * noise(p * 2.07 + 17.3) + 0.15 * noise(p * 4.13 + 41.9); }

// Foam that forms and dissolves: two noise fields drifting apart, blended over time, so patches never pop.
float foam(vec2 p, float t) {
    float a = fbm(p + vec2(0.0, t * 0.37));
    float b = fbm(p * 1.13 + vec2(t * 0.29, 5.1));
    return mix(a, b, 0.5 + 0.5 * sin(t * 0.6 + p.x * 0.07));
}

float luma(vec3 color) { return dot(color, vec3(0.299, 0.587, 0.114)); }

void main() {
    // Shade in whole foam pixels, like the art around it.
    vec2 scene = (floor(vScene / uPixel) + 0.5) * uPixel;
    vec2 local = uToLocal * (scene - uCenter);
    // On the sea plane: undo the three-quarter view's squash across the beam.
    float along = local.x;
    float across = local.y / uForeshortening;
    float stern = uHull.x;
    float bow = uHull.y;
    float halfBeam = uHull.z;
    vec2 seed = vec2(uSeed * 91.7, uSeed * 37.3);
    float dissolve = uSeconds * uFoam.w;

    // The visible waterline: a straight line along the near side of the hull, from the stern to just short of the bow.
    // Every effect is measured from this line, so ripples and foam run alongside the hull rather than ringing it.
    vec2 lineStern = vec2(stern, halfBeam * 0.85);
    vec2 lineBow = vec2(bow, halfBeam * 0.25);
    vec2 point = vec2(along, across);
    vec2 span = lineBow - lineStern;
    float position = clamp(dot(point - lineStern, span) / dot(span, span), 0.0, 1.0);
    float hull = length(point - (lineStern + span * position));
    // Inside the hull, well above the line, stays clear: that water is behind the ship.
    float lineAcross = mix(lineStern.y, lineBow.y, clamp((along - stern) / (bow - stern), 0.0, 1.0));
    float inHull = step(stern, along) * step(along, bow) * step(across, lineAcross - halfBeam * 0.6);
    float outside = 1.0 - inHull;

    // The ocean's own swell at this spot, so ripples rise and fall with the waves around them.
    float swell = sin(dot(scene / uScene, uSwell) * 31.4 - uTime);

    // Hull ripples: crests parallel to the waterline, moving away from it.
    float ripplePhase = hull * uRipple.y * 0.628 - uTime * 2.2 + swell * 0.9 + fbm(local * 0.06 + seed) * 2.5;
    float ripple = smoothstep(0.35, 0.85, sin(ripplePhase)) * exp(-pow(hull / uRipple.z, 1.5)) * uRipple.x;
    ripple *= 0.85 + 0.15 * swell;

    // Stern wake: one long, thin V. Its arms leave the stern at the hull's two sides and slowly part; it is strongest at
    // the stern and thins out to nothing at its far end.
    float behind = stern - along;
    float reach = behind / uWake.x;
    float started = smoothstep(-0.04, 0.03, reach);
    float strongNear = clamp(1.0 - reach, 0.0, 1.0);
    float meander = (fbm(vec2(behind * 0.05 - uSeconds * 0.11, 3.7) + seed) - 0.5) * (1.5 + behind * 0.06);
    float wake = 0.0;
    for (int line = 0; line < 2; line++) {
        float mirror = line == 0 ? 1.0 : -1.0;
        float arm = uWake.y * 0.3 + max(behind, 0.0) * uWake.z;
        float offset = across * mirror - arm + meander;
        // Thin, and only a little wider toward the end; the two arms differ slightly so the V never looks mirrored.
        float width = 4.0 + max(behind, 0.0) * mix(0.03, 0.045, float(line));
        float armLine = exp(-pow(offset / width, 2.0));
        // Foam drifts back along the arm and breaks it into dashes that come and go.
        vec2 drift = vec2((behind - uSeconds * uFoam.x) * 0.09, offset * 0.2) + vec2(float(line) * 23.7, float(line) * 11.3);
        float churn = foam(drift + seed, dissolve);
        float broken = mix(0.35, 1.0, smoothstep(0.38, 0.5, churn));
        wake = max(wake, armLine * broken);
    }
    // A short churned patch right behind the stern, between the arms.
    float churned = foam(vec2((behind - uSeconds * uFoam.x) * 0.12, across * 0.15) + seed * 3.1, dissolve);
    float stirred = exp(-pow(across / (uWake.y * 0.8), 2.0)) * (1.0 - smoothstep(0.0, 0.18, reach)) * smoothstep(0.45, 0.55, churned) * 0.7;
    wake = min(max(wake, stirred) * started * strongNear * uWake.w * 1.4, 1.0);

    // Bow wave: a short push of water off the bow, broken into foam now and then.
    float forward = smoothstep(mix(stern, bow, 0.6), bow, along + 4.0);
    float bowBand = exp(-pow(max(hull, 0.0) / (uRipple.z * 0.55), 2.0)) * forward;
    float spray = foam(vec2(hull * 0.25 - uSeconds * 1.1, across * 0.2) + seed * 1.7, dissolve * 1.6);
    float bowFoam = bowBand * (smoothstep(0.5, 0.57, spray) * 0.75 + 0.25);

    // Loose foam scattered near the hull.
    float patches = smoothstep(0.66, 0.7, foam(local * 0.09 + seed * 2.3, dissolve)) * exp(-max(hull, 0.0) / (uRipple.z * 1.4));

    float strength = max(max(wake * 1.35, bowFoam * 0.8), max(ripple, patches * 0.6)) * outside * uFade;

    // A sunk ship leaves only rings, spreading from where it went down. They are squashed like the placement grid's
    // cells, so they lie flat on the same isometric sea.
    if (uSink > 0.0) {
        vec2 wreck = uCenter + mat2(uAxis, uBeam) * vec2((stern + bow) * 0.5, 0.0);
        vec2 offset = scene - wreck;
        float fromWreck = length(vec2(offset.x, offset.y / uSinkFlatten));
        float rings = 0.0;
        for (int ring = 0; ring < 3; ring++) {
            // Each ring starts a little after the last and spreads more slowly.
            float age = clamp((uSink - float(ring) * 0.16) / (1.0 - float(ring) * 0.16), 0.0, 1.0);
            float radius = uSinkRadius * (1.0 - pow(1.0 - age, 2.0)) * (1.0 - float(ring) * 0.18);
            float width = 2.5 + age * 4.0;
            float broken = mix(0.45, 1.0, smoothstep(0.35, 0.5, foam(vec2(atan(offset.y / uSinkFlatten, offset.x) * 3.0, fromWreck * 0.05) + seed + float(ring) * 7.1, dissolve)));
            rings = max(rings, exp(-pow((fromWreck - radius) / width, 2.0)) * step(0.001, age) * pow(1.0 - age, 1.3) * broken);
        }
        // Churned water over the wreck, settling quickly.
        float churn = smoothstep(0.45, 0.6, foam(local * 0.12 + seed, dissolve * 2.0)) * exp(-pow(fromWreck / (uSinkRadius * 0.3), 2.0)) * (1.0 - smoothstep(0.0, 0.45, uSink));
        strength = max(rings, churn * 0.8) * uRipple.x * 1.1;
    }
    // Flat steps of shade rather than a smooth gradient, then scaled to the foam's opacity.
    float shade = floor(clamp(strength, 0.0, 1.0) * uShades + 0.25) / uShades;
    if (shade <= 0.0) discard;
    // foamOpacity is the typical patch; faint shades stay visible and the brightest crests reach about twice it.
    float alpha = min(uFoam.y * (0.6 + 1.6 * shade), 0.85);

    // Foam takes its brightness from the sea under it, so it never glows at night.
    vec2 uv = scene / uScene * uCoverScale + uCoverOffset;
    vec3 sea = texture2D(uImage, uv).rgb;
    float light = clamp(0.45 + luma(sea) * 1.1, 0.45, 1.0);
    vec3 color = mix(vec3(0.66, 0.8, 0.9), vec3(0.9, 0.93, 0.9), step(0.5, shade)) * light;
    gl_FragColor = vec4(color, alpha);
}`;

const uniformNames = ['uImage', 'uCoverScale', 'uCoverOffset', 'uScene', 'uPixel', 'uShades', 'uTime', 'uSeconds', 'uSwell',
    'uCenter', 'uAxis', 'uBeam', 'uBounds', 'uToLocal', 'uForeshortening', 'uHull', 'uWake', 'uFoam', 'uRipple', 'uFade', 'uSink', 'uSinkRadius', 'uSinkFlatten', 'uSeed'] as const;
type Uniforms = Record<(typeof uniformNames)[number], WebGLUniformLocation | null>;

/** Compiles and links a program whose position attribute is bound to location 0, so programs can share one quad buffer. */
export function linkProgram(gl: WebGLRenderingContext, vertexSource: string, fragmentSource: string) {
    const compile = (type: number, source: string) => {
        const shader = gl.createShader(type);
        if (!shader) throw new Error('Could not create a shader.');
        gl.shaderSource(shader, source);
        gl.compileShader(shader);
        if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
            const log = gl.getShaderInfoLog(shader);
            gl.deleteShader(shader);
            throw new Error(log ?? 'Shader failed to compile.');
        }
        return shader;
    };
    const program = gl.createProgram();
    const vertex = compile(gl.VERTEX_SHADER, vertexSource);
    const fragment = compile(gl.FRAGMENT_SHADER, fragmentSource);
    gl.attachShader(program, vertex);
    gl.attachShader(program, fragment);
    gl.bindAttribLocation(program, 0, 'aPosition');
    gl.linkProgram(program);
    gl.deleteShader(vertex);
    gl.deleteShader(fragment);
    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
        const log = gl.getProgramInfoLog(program);
        gl.deleteProgram(program);
        throw new Error(log ?? 'Shader failed to link.');
    }
    return program;
}

/** What the wake layer draws in one frame. */
export interface WakeFrame {
    /** The ocean's animation time, already scaled by its preset speed. */
    time: number;
    /** Real seconds of animation. */
    seconds: number;
    ships: readonly WaterShip[];
    /** Whole-pixel bob of each ship. */
    bobs: ReadonlyMap<string, number>;
    /** 1 while afloat, easing to 0 after sinking. */
    fades: ReadonlyMap<string, number>;
}

/**
 * Wakes, hull ripples and foam, drawn into the ocean's WebGL context right after the sea, so they sit under the ship
 * canvas. Expects the ocean's quad buffer bound at attribute 0 and its image on texture unit 0.
 */
export class WakeLayer {
    private readonly program: WebGLProgram;
    private readonly uniforms: Uniforms;

    constructor(private readonly gl: WebGLRenderingContext, private readonly scene: { width: number; height: number },
        private readonly weather: WaterWeather, swellDirection: readonly [number, number]) {
        this.program = linkProgram(gl, vertexSource, fragmentSource);
        gl.useProgram(this.program);
        this.uniforms = Object.fromEntries(uniformNames.map((name) => [name, gl.getUniformLocation(this.program, name)])) as Uniforms;
        const { uniforms } = this;
        gl.uniform1i(uniforms.uImage, 0);
        gl.uniform2f(uniforms.uScene, scene.width, scene.height);
        gl.uniform1f(uniforms.uPixel, foamPixel);
        gl.uniform1f(uniforms.uShades, foamShades);
        gl.uniform2f(uniforms.uSwell, swellDirection[0], swellDirection[1]);
    }

    draw(frame: WakeFrame, cover: { scaleX: number; scaleY: number; offsetX: number; offsetY: number }) {
        const { gl, uniforms, weather } = this;
        gl.useProgram(this.program);
        gl.enable(gl.BLEND);
        gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA);
        gl.uniform2f(uniforms.uCoverScale, cover.scaleX, cover.scaleY);
        gl.uniform2f(uniforms.uCoverOffset, cover.offsetX, cover.offsetY);
        gl.uniform1f(uniforms.uTime, frame.time);
        gl.uniform1f(uniforms.uSeconds, frame.seconds);

        for (const ship of frame.ships) {
            const fade = frame.fades.get(ship.id) ?? 0;
            if (fade <= 0) continue;
            const profile = waterProfiles[ship.size];
            const { axis, beam, foreshortening } = facings[ship.facing];
            const hullLength = ship.bow - ship.stern;
            const halfBeam = ship.halfBeam / foreshortening;
            const wakeLength = hullLength * profile.wakeLength * ship.wakeScale;
            const wakeStart = halfBeam * profile.wakeWidth * ship.wakeScale;
            const spread = Math.tan(profile.wakeSpread * Math.PI / 180);
            const ripple = profile.rippleRadius * Math.max(1, weather.ripple);
            // Generous enough for every effect to fade out before the quad's edge.
            // Each wake is centered on a waterline, up to 0.85 half-beams off the axis.
            const reachAcross = Math.max(halfBeam + ripple * 3, halfBeam * 0.85 + wakeStart + wakeLength * spread + 12) * foreshortening;
            const determinant = axis[0] * beam[1] - axis[1] * beam[0];

            gl.uniform2f(uniforms.uCenter, ship.x, ship.y + (frame.bobs.get(ship.id) ?? 0));
            gl.uniform2f(uniforms.uAxis, axis[0], axis[1]);
            gl.uniform2f(uniforms.uBeam, beam[0], beam[1]);
            // A sunk ship's quad covers only its rings, centered where the hull was.
            const sinkRadius = hullLength * 0.6;
            const middle = (ship.stern + ship.bow) / 2;
            const sinking = !ship.afloat;
            // Generous: the hull's frame is tilted against the screen-aligned rings.
            if (sinking) gl.uniform4f(uniforms.uBounds, middle - sinkRadius - 10, middle + sinkRadius + 10, -sinkRadius * 0.6 - 10, sinkRadius * 0.6 + 10);
            else gl.uniform4f(uniforms.uBounds, ship.stern - wakeLength - 6, ship.bow + ripple * 3, -reachAcross, reachAcross);
            gl.uniform1f(uniforms.uSink, sinking ? Math.max(0.001, 1 - fade) : 0);
            gl.uniform1f(uniforms.uSinkRadius, sinkRadius);
            gl.uniform1f(uniforms.uSinkFlatten, sinkRingFlatten);
            // Inverse of the [axis beam] basis, column-major.
            gl.uniformMatrix2fv(uniforms.uToLocal, false, [beam[1] / determinant, -axis[1] / determinant, -beam[0] / determinant, axis[0] / determinant]);
            gl.uniform1f(uniforms.uForeshortening, foreshortening);
            gl.uniform3f(uniforms.uHull, ship.stern, ship.bow, halfBeam);
            gl.uniform4f(uniforms.uWake, wakeLength, wakeStart, spread, profile.wakeOpacity);
            gl.uniform4f(uniforms.uFoam, profile.wakeSpeed, profile.foamOpacity * weather.foam, profile.foamIntensity * weather.foam, profile.foamDissolve);
            gl.uniform3f(uniforms.uRipple, profile.rippleAmplitude * weather.ripple, profile.rippleFrequency, ripple);
            gl.uniform1f(uniforms.uFade, fade);
            gl.uniform1f(uniforms.uSeed, ship.seed);
            gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
        }
        gl.disable(gl.BLEND);
    }

    destroy() {
        this.gl.deleteProgram(this.program);
    }
}
