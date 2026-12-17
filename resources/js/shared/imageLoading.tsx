import { createContext, useCallback, useContext, useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { Panel } from './ui';

const loadedUrls = new Set<string>();

/** Set by an ImageGate that is still waiting: images report while loading, and the returned function says they are done. */
const GateContext = createContext<(() => () => void) | null>(null);

/** Longest an ImageGate waits before showing its page anyway, in milliseconds. */
const MAX_GATE_WAIT = 10_000;

/** Whether the image can be drawn at once: loaded this session, or already in the browser's cache. */
function isImageReady(url: string) {
    if (loadedUrls.has(url)) return true;
    const probe = new Image();
    probe.src = url;
    if (probe.complete && probe.naturalWidth > 0) {
        loadedUrls.add(url);
        return true;
    }
    return false;
}

/** Whether the image at `url` has finished loading (or failed), so a spinner can stand in until then. */
export function useImageLoaded(url: string) {
    const [loaded, setLoaded] = useState(() => isImageReady(url));
    const track = useContext(GateContext);

    // Hold the surrounding ImageGate on its spinner until this image is in.
    useLayoutEffect(() => {
        if (loaded || !url || !track) return;
        return track();
    }, [loaded, url, track]);

    useEffect(() => {
        if (isImageReady(url)) {
            setLoaded(true);
            return;
        }
        setLoaded(false);
        let active = true;
        const image = new Image();
        const finish = () => {
            loadedUrls.add(url);
            if (active) setLoaded(true);
        };
        image.onload = finish;
        image.onerror = finish;
        image.src = url;
        return () => { active = false; };
    }, [url]);

    return loaded;
}

/** A small spinning ring, shown in place of an image or scene that is still loading. */
export function Spinner({ className = 'size-6' }: { className?: string }) {
    return <span role="status" aria-label="Loading"
        className={`inline-block aspect-square shrink-0 animate-spin rounded-full border-2 border-gold/25 border-t-gold ${className}`} />;
}

/** A page-sized loading state: a large spinner with a line saying what is on its way. */
export function LoadingPanel({ children }: { children: ReactNode }) {
    return <Panel className="grid min-h-48 place-items-center content-center gap-3 text-sm text-muted">
        <Spinner className="size-10 border-4" />
        <p role="status">{children}</p>
    </Panel>;
}

/**
 * Shows a LoadingPanel until every image inside (those using useImageLoaded) has loaded, then the whole page at once.
 * The page is rendered hidden meanwhile so its images start loading. Images that appear later show their own spinner.
 */
export function ImageGate({ label, children }: { label: string; children: ReactNode }) {
    const pending = useRef(0);
    const [ready, setReady] = useState(false);
    const [, setChecks] = useState(0);

    const track = useCallback(() => {
        pending.current += 1;
        return () => {
            pending.current -= 1;
            setChecks((count) => count + 1);
        };
    }, []);

    // Runs after the images inside have reported, before paint, so a page with cached images never shows the spinner.
    useLayoutEffect(() => {
        if (!ready && pending.current === 0) setReady(true);
    });

    useEffect(() => {
        const timer = setTimeout(() => setReady(true), MAX_GATE_WAIT);
        return () => clearTimeout(timer);
    }, []);

    return <GateContext.Provider value={ready ? null : track}>
        {!ready && <LoadingPanel>{label}</LoadingPanel>}
        <div className={ready ? 'contents' : 'hidden'}>{children}</div>
    </GateContext.Provider>;
}

/** A decorative image that shows a spinner until it has loaded. `className` sizes the box. */
export function LoadingImage({ src, className = '', imageClassName = '' }: { src: string; className?: string; imageClassName?: string }) {
    const loaded = useImageLoaded(src);
    // Cached art arrives within a frame or two; wait briefly before showing a spinner so it doesn't flash.
    const [slow, setSlow] = useState(false);

    useEffect(() => {
        if (loaded) return;
        setSlow(false);
        const timer = setTimeout(() => setSlow(true), 150);
        return () => clearTimeout(timer);
    }, [loaded, src]);

    return <span className={`relative inline-grid place-items-center ${className}`} aria-hidden="true">
        <img src={src} alt="" draggable={false} className={`size-full ${imageClassName} ${loaded ? '' : 'opacity-0'}`} />
        {!loaded && slow && <span className="absolute inset-0 grid place-items-center"><Spinner className="size-5" /></span>}
    </span>;
}
