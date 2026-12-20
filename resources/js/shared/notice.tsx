import { useEffect, useState } from 'react';

/** How long a success notice stays on screen. */
const NOTICE_MS = 4000;

const noticeEvents = new EventTarget();

/** Show a success message as a toast at the bottom right of the screen, e.g. after a request succeeded. */
export function showNotice(message: string) {
    noticeEvents.dispatchEvent(new CustomEvent('notice', { detail: message }));
}

let nextId = 0;

export function NoticeToasts() {
    const [notice, setNotice] = useState<{ id: number; message: string } | null>(null);

    useEffect(() => {
        const listener = (event: Event) => setNotice({ id: nextId++, message: (event as CustomEvent<string>).detail });
        noticeEvents.addEventListener('notice', listener);
        return () => noticeEvents.removeEventListener('notice', listener);
    }, []);

    // Each new notice restarts the timer.
    useEffect(() => {
        if (!notice) return;
        const timer = setTimeout(() => setNotice(null), NOTICE_MS);
        return () => clearTimeout(timer);
    }, [notice]);

    // The live region stays mounted so screen readers announce each message.
    return <div role="status" aria-live="polite" className="pointer-events-none fixed right-6 bottom-6 left-6 z-50 flex justify-end">
        {notice && <p key={notice.id} className="rounded-md border border-success/50 bg-deep/95 px-4 py-2 text-sm text-success shadow-[0_8px_24px_rgba(0,0,0,0.6)]">
            {notice.message}
        </p>}
    </div>;
}

/** Several timers can finish together, so these stack; each leaves on its own. */
