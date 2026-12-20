import { useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';

const SHOW_DELAY_MS = 250;
const GAP_PX = 6;
const EDGE_PX = 8;

export function Tooltip({ label, overflowOnly = false, className = 'inline-flex', children }: {
    label: ReactNode;
    overflowOnly?: boolean;
    className?: string;
    children: ReactNode;
}) {
    const id = useId();
    const anchor = useRef<HTMLSpanElement>(null);
    const bubble = useRef<HTMLDivElement>(null);
    const timer = useRef<number | undefined>(undefined);
    const [open, setOpen] = useState(false);
    const [position, setPosition] = useState<{ left: number; top: number } | null>(null);

    const show = () => {
        window.clearTimeout(timer.current);
        if (!label || (overflowOnly && !isTruncated(anchor.current))) return;
        timer.current = window.setTimeout(() => setOpen(true), SHOW_DELAY_MS);
    };
    const hide = () => {
        window.clearTimeout(timer.current);
        setOpen(false);
        setPosition(null);
    };

    useEffect(() => () => window.clearTimeout(timer.current), []);

    useEffect(() => {
        if (!open) return;
        const close = (event: KeyboardEvent) => { if (event.key === 'Escape') hide(); };
        window.addEventListener('keydown', close);
        window.addEventListener('scroll', hide, true);
        return () => {
            window.removeEventListener('keydown', close);
            window.removeEventListener('scroll', hide, true);
        };
    }, [open]);

    useLayoutEffect(() => {
        if (!open || !anchor.current || !bubble.current) return;
        const target = anchor.current.getBoundingClientRect();
        const tip = bubble.current.getBoundingClientRect();
        const above = target.top - tip.height - GAP_PX;
        const top = above >= EDGE_PX ? above : target.bottom + GAP_PX;
        const centered = target.left + target.width / 2 - tip.width / 2;
        const left = Math.min(Math.max(EDGE_PX, centered), window.innerWidth - tip.width - EDGE_PX);
        setPosition({ left, top });
    }, [open, label]);

    return <span ref={anchor} className={className} aria-describedby={open ? id : undefined}
        onPointerEnter={show} onPointerLeave={hide} onFocus={show} onBlur={hide}>
        {children}
        {open && createPortal(
            <div ref={bubble} id={id} role="tooltip"
                style={{ left: position?.left ?? 0, top: position?.top ?? 0, visibility: position ? 'visible' : 'hidden' }}
                className="pointer-events-none fixed z-50 max-w-72 rounded-md border border-brass bg-ink/95 px-2.5 py-1 font-body text-sm text-text shadow-[0_4px_12px_var(--color-abyss)]">
                {label}
            </div>,
            document.body,
        )}
    </span>;
}

function isTruncated(element: HTMLElement | null): boolean {
    if (!element) return false;
    const nodes = [element, ...Array.from(element.querySelectorAll<HTMLElement>('*'))];
    return nodes.some((node) => node.scrollWidth > node.clientWidth);
}
