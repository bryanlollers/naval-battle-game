import { useEffect, useState } from 'react';

const loadedUrls = new Set<string>();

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

/**
 * Downloads images in the background so pages can show them at once. No cleanup: a download left to finish only fills
 * the cache, while clearing `src` would log a load error.
 */
export function preloadImages(urls: Iterable<string>) {
    for (const url of urls) {
        if (loadedUrls.has(url)) continue;
        const image = new Image();
        image.onload = () => loadedUrls.add(url);
        image.src = url;
    }
}

/** Whether the image at `url` has finished loading (or failed), so a spinner can stand in until then. */
export function useImageLoaded(url: string) {
    const [loaded, setLoaded] = useState(() => isImageReady(url));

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

/** A decorative image that shows a spinner until it has loaded. `className` sizes the box. */
export function LoadingImage({ src, className = '', imageClassName = '' }: { src: string; className?: string; imageClassName?: string }) {
    const loaded = useImageLoaded(src);

    return <span className={`relative inline-grid place-items-center ${className}`} aria-hidden="true">
        <img src={src} alt="" draggable={false} className={`size-full ${imageClassName} ${loaded ? '' : 'opacity-0'}`} />
        {!loaded && <span className="absolute inset-0 grid place-items-center"><Spinner className="size-5" /></span>}
    </span>;
}
