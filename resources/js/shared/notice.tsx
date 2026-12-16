import { useEffect, useState } from 'react';
import { woodTexture } from './ui';

/** How long a success notice stays on screen. */
const NOTICE_MS = 4000;
/** How long a finished-timer toast stays on screen. */
const TIMER_NOTICE_MS = 6000;

const noticeEvents = new EventTarget();

/** Show a success message as a toast at the bottom right of the screen, e.g. after a request succeeded. */
export function showNotice(message: string) {
    noticeEvents.dispatchEvent(new CustomEvent('notice', { detail: message }));
}

interface TimerNotice {
    title: string;
    message: string;
}

/** Announce a finished timer (ship built, repair done, ...) as a toast at the top right of the screen. */
export function showTimerNotice(notice: TimerNotice) {
    noticeEvents.dispatchEvent(new CustomEvent('timer', { detail: notice }));
}

let nextId = 0;

/** The toasts for success notices and finished timers. Mount once, in the app layout. */
export function NoticeToasts() {
    return <>
        <SuccessToast />
        <TimerToasts />
    </>;
}

function SuccessToast() {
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
function TimerToasts() {
    const [notices, setNotices] = useState<(TimerNotice & { id: number })[]>([]);

    useEffect(() => {
        const timers = new Set<ReturnType<typeof setTimeout>>();
        const listener = (event: Event) => {
            const id = nextId++;
            setNotices((current) => [...current, { ...(event as CustomEvent<TimerNotice>).detail, id }]);
            const timer = setTimeout(() => {
                timers.delete(timer);
                setNotices((current) => current.filter((notice) => notice.id !== id));
            }, TIMER_NOTICE_MS);
            timers.add(timer);
        };
        noticeEvents.addEventListener('timer', listener);
        return () => {
            noticeEvents.removeEventListener('timer', listener);
            timers.forEach(clearTimeout);
        };
    }, []);

    return <ul role="status" aria-live="polite" className="pointer-events-none fixed top-6 right-6 z-50 grid w-[min(20rem,calc(100vw-3rem))] gap-2">
        {notices.map((notice) => <li key={notice.id}
            className={`grid gap-0.5 rounded-md border border-gold/60 bg-surface px-4 py-3 shadow-[0_8px_24px_rgba(0,0,0,0.6)] ${woodTexture}`}>
            <strong className="font-display text-sm text-gold">{notice.title}</strong>
            <span className="text-sm text-text">{notice.message}</span>
        </li>)}
    </ul>;
}
