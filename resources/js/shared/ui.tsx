import { createContext, useContext, type ButtonHTMLAttributes, type CSSProperties, type InputHTMLAttributes, type ReactNode, type Ref } from 'react';

const buttonBase = 'inline-flex items-center justify-center gap-1 rounded-md border px-4 py-2 text-sm font-semibold transition-colors '
    + 'cursor-pointer disabled:cursor-not-allowed disabled:opacity-50';

const buttonVariants = {
    default: 'border-line bg-raised text-text enabled:hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/15',
    primary: 'border-gold bg-gold text-ink enabled:hover:bg-gold-light aria-pressed:bg-gold-light aria-pressed:ring-2 aria-pressed:ring-gold/50',
    confirm: 'border-enemy bg-maroon text-text enabled:hover:bg-maroon-light',
};

export function Button({ variant = 'default', className = '', type = 'button', ...props }:
    ButtonHTMLAttributes<HTMLButtonElement> & { variant?: keyof typeof buttonVariants; ref?: Ref<HTMLButtonElement> }) {
    return <button type={type} className={`${buttonBase} ${buttonVariants[variant]} ${className}`} {...props} />;
}

/**
 * A button label that switches between texts (e.g. "Save" and "Saving…") without the button changing width:
 * every text shares one grid cell, and only the current one is visible.
 */
export function SwapLabel({ current, labels }: { current: string; labels: string[] }) {
    return <span className="inline-grid justify-items-center">
        {labels.map((label) => <span key={label} className={`col-start-1 row-start-1 ${label === current ? '' : 'invisible'}`}>{label}</span>)}
    </span>;
}

export const inputClass = 'w-full rounded-md border border-line bg-ink px-3 py-2 text-text outline-none focus:border-gold disabled:opacity-60';

/** Themed radio button: a ring that fills with a gold dot when checked. Native input, so it keeps keyboard and form behaviour. */
export const radioClass = 'size-4 shrink-0 cursor-pointer appearance-none rounded-full border-2 border-line bg-ink transition-colors '
    + 'checked:border-gold checked:bg-[radial-gradient(circle,var(--color-gold)_38%,transparent_45%)] '
    + 'hover:border-gold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold disabled:cursor-not-allowed';

/**
 * A themed range slider: a dark track filled in gold up to the thumb. Set the fill with the --fill custom property as a
 * percentage, e.g. style={{ '--fill': '40%' }}.
 */
export const rangeClass = 'h-2 w-full cursor-pointer appearance-none rounded-full border border-line outline-none '
    + 'bg-[linear-gradient(to_right,var(--fill-color,var(--color-gold))_var(--fill,0%),var(--color-ink)_var(--fill,0%))] '
    + 'focus-visible:ring-2 focus-visible:ring-gold/50 disabled:cursor-default disabled:opacity-60 '
    + '[&::-webkit-slider-thumb]:size-5 [&::-webkit-slider-thumb]:cursor-pointer [&::-webkit-slider-thumb]:appearance-none [&::-webkit-slider-thumb]:rounded-full [&::-webkit-slider-thumb]:border-2 [&::-webkit-slider-thumb]:border-brass [&::-webkit-slider-thumb]:bg-gold [&::-webkit-slider-thumb]:shadow-[0_1px_4px_var(--color-abyss)] [&::-webkit-slider-thumb]:transition-colors [&::-webkit-slider-thumb]:hover:bg-gold-light '
    + '[&::-moz-range-thumb]:size-5 [&::-moz-range-thumb]:cursor-pointer [&::-moz-range-thumb]:appearance-none [&::-moz-range-thumb]:rounded-full [&::-moz-range-thumb]:border-2 [&::-moz-range-thumb]:border-brass [&::-moz-range-thumb]:bg-gold [&::-moz-range-thumb]:shadow-[0_1px_4px_var(--color-abyss)] [&::-moz-range-thumb]:transition-colors [&::-moz-range-thumb]:hover:bg-gold-light';

/** Add to rangeClass for a muted slider: greys out the fill and thumb while keeping it usable. */
export const rangeMutedClass = '[--fill-color:var(--color-brass)] [&::-webkit-slider-thumb]:bg-muted! [&::-webkit-slider-thumb]:hover:bg-text! '
    + '[&::-moz-range-thumb]:bg-muted! [&::-moz-range-thumb]:hover:bg-text!';

export function Field({ label, ...props }: InputHTMLAttributes<HTMLInputElement> & { label: string }) {
    return <label className="grid gap-1 text-sm font-medium">
        {label}
        <input className={inputClass} {...props} />
    </label>;
}

type FrameKind = 'banner' | 'panel';

/**
 * A box with a rope and timber frame (app.css --frame-*). Its transparent border reserves the frame's width (--frame-w);
 * render <FrameLayers> as its first child to draw the background and the frame.
 */
export const framedBox: Record<FrameKind, string> = {
    banner: 'relative isolate border-transparent [--frame-w:clamp(36px,5vw,52px)] border-(length:--frame-w)',
    panel: 'relative isolate border-transparent [--frame-w:clamp(26px,3.5vw,36px)] border-(length:--frame-w)',
};

const frameImages: Record<FrameKind, string> = {
    banner: '[border-image:var(--frame-banner)_170_round]',
    panel: '[border-image:var(--frame-panel)_200_round]',
};

/** How far in from the frame's outer edge the background starts, so it ends under the timber and never shows past the frame. */
const backdropInsets: Record<FrameKind, string> = {
    banner: 'inset-y-[calc(5px-var(--frame-w))] inset-x-[calc(3px-var(--frame-w))]',
    panel: 'inset-[calc(3px-var(--frame-w))]',
};

/**
 * The background (className and style: bg-* classes, a background image) behind everything in a framed box, inset from the
 * frame's outer edge, and the frame itself drawn over it. Corners: 170px (banner) or 200px (panel) of the source, sides repeated.
 */
export function FrameLayers({ frame, className = '', style }: { frame: FrameKind; className?: string; style?: CSSProperties }) {
    return <>
        <span aria-hidden="true" data-frame className={`pointer-events-none absolute -z-10 ${backdropInsets[frame]} ${className}`} style={style} />
        <span aria-hidden="true" data-frame className={`pointer-events-none absolute inset-[calc(-1*var(--frame-w))] border-(length:--frame-w) ${frameImages[frame]}`} />
    </>;
}

export const parchment = "relative isolate overflow-hidden bg-[url('/textures/parchment.webp')] bg-cover bg-center p-[clamp(16px,3vw,32px)] shadow-[0_6px_18px_color-mix(in_srgb,var(--color-abyss)_70%,transparent)]";

export function ParchmentEdge() {
    return <span aria-hidden="true" className="pointer-events-none absolute -inset-px z-10 border-[clamp(16px,3vw,32px)] border-transparent [border-image:url('/textures/chart-frame.webp')_140_round] mix-blend-multiply" />;
}

/** Wood grain over a panel's background color: the grayscale texture overlays and tints to that color. Add to a bg-* surface. */
export const woodTexture = 'bg-(image:--texture-wood) bg-size-[1344px_auto] bg-blend-overlay';

/** Depth for panels nested in a Panel, in place of a border: recessed into it, with inner shadow along the top and a faint lit bottom lip. */
export const insetPanel = 'shadow-[inset_0_3px_10px_color-mix(in_srgb,var(--color-abyss)_85%,transparent),inset_0_1px_2px_var(--color-abyss),0_1px_0_color-mix(in_srgb,var(--color-text)_6%,transparent)]';

export function Spinner({ className = 'size-6' }: { className?: string }) {
    return <span role="status" aria-label="Loading"
        className={`inline-block aspect-square shrink-0 animate-spin rounded-full border-2 border-gold/25 border-t-gold ${className}`} />;
}

export const PanelLoading = createContext<ReactNode>(null);

export function Panel({ className = '', children, loading, ...props }: { className?: string; children: ReactNode; loading?: ReactNode; 'aria-labelledby'?: string }) {
    const gateLabel = useContext(PanelLoading);
    const label = loading ?? gateLabel;
    return <section aria-busy={label ? true : undefined}
        className={`${framedBox.panel} ${className} ${label ? 'min-h-48 [&>:not([data-frame])]:invisible' : ''}`} {...props}>
        <FrameLayers frame="panel" className={`bg-surface ${woodTexture}`} />
        {label && <div data-frame className="absolute inset-0 z-10 grid place-items-center content-center gap-3 text-sm text-muted">
            <Spinner className="size-10 border-4" />
            <p role="status">{label}</p>
        </div>}
        <PanelLoading.Provider value={null}>{children}</PanelLoading.Provider>
    </section>;
}

/** wide: room for side-by-side choices, such as the onboarding factions. */
export function AccountPanel({ children, wide = false, ...props }: { children: ReactNode; wide?: boolean; 'aria-labelledby'?: string }) {
    return <Panel className={`mx-auto grid w-full gap-4 ${wide ? 'max-w-6xl' : 'max-w-md'}`} {...props}>{children}</Panel>;
}

/** Thin gold progress bar on a dark track, used for experience and timers. */
export function ProgressBar({ value, max, label }: { value: number; max: number; label: string }) {
    const percent = max > 0 ? Math.min(100, Math.max(0, (value / max) * 100)) : 0;

    return <div className="h-2 overflow-hidden rounded-full bg-ink" role="progressbar" aria-label={label}
        aria-valuemin={0} aria-valuemax={max} aria-valuenow={Math.round(value)}>
        <div className="h-full bg-gold transition-[width] duration-1000 ease-linear" style={{ width: `${percent}%` }} />
    </div>;
}

export function ErrorText({ children }: { children: ReactNode }) {
    return <p className="text-sm text-danger" role="alert">{children}</p>;
}

export function Details({ items, columns = false }: { items: [string, ReactNode][]; columns?: boolean | 4 }) {
    return <dl className={columns === 4 ? 'grid grid-cols-2 gap-2 sm:grid-cols-4' : columns ? 'grid grid-cols-2 gap-2 sm:grid-cols-3' : 'grid gap-2'}>
        {items.map(([label, value]) => <div key={label} className="rounded-md border border-line bg-ink px-3 py-2">
            <dt className="text-xs uppercase tracking-wider text-muted">{label}</dt>
            <dd className="font-semibold">{value}</dd>
        </div>)}
    </dl>;
}
