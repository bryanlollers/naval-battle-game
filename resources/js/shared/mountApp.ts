import type { ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';

/** Kept on the element itself, so it outlives any module that Vite's hot reload re-runs. */
const rootKey = Symbol.for('naval-battle.root');

type Mount = HTMLElement & { [rootKey]?: Root };

/**
 * Render an entry point's app into its element. Vite's hot reload can re-run an entry file in the open page; a second
 * createRoot on the same element would leave two React roots fighting over it, so the existing root is reused.
 */
export function mountApp(elementId: string, app: ReactNode): void {
    const element = document.getElementById(elementId) as Mount | null;
    if (!element) return;
    element[rootKey] ??= createRoot(element);
    element[rootKey].render(app);
    // Keeps game art in a cache between visits (public/sw.js).
    if ('serviceWorker' in navigator) void navigator.serviceWorker.register('/sw.js').catch(() => undefined);
}
