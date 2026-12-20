import { useEffect, useId, useLayoutEffect, useRef, useState, type KeyboardEvent } from 'react';

export interface SelectOption {
    value: string;
    label: string;
    inlineDescription?: string;
    /** Second line shown under the label in the open list. */
    description?: string;
    /** Listed but cannot be picked. */
    disabled?: boolean;
    /** Extra classes for the label text, e.g. a rarity color. */
    labelClassName?: string;
}

interface SelectProps {
    autoPlacement?: boolean;
    value: string;
    options: SelectOption[];
    onChange: (value: string) => void;
    /** Shown when no option matches the value. */
    placeholder?: string;
    disabled?: boolean;
    /** Extra classes for the trigger button, e.g. size or text tweaks. */
    className?: string;
    /** Only needed when no wrapping <label> names the select. */
    'aria-label'?: string;
}

/** Themed dropdown in place of the native <select>: a button that opens a listbox. Works with mouse and keyboard. */
export function Select({ value, options, onChange, placeholder = 'Choose…', disabled = false, className = '', autoPlacement = false, ...props }: SelectProps) {
    const listId = useId();
    const root = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);
    const list = useRef<HTMLUListElement>(null);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const selected = options.find((option) => option.value === value);

    useLayoutEffect(() => {
        const trigger = button.current;
        const menu = list.current;
        if (!open || !autoPlacement || !trigger || !menu) return;

        const place = (event?: Event) => {
            if (event?.target === menu) return;
            const rect = trigger.getBoundingClientRect();
            const above = rect.top - 8;
            const below = window.innerHeight - rect.bottom - 8;
            menu.style.maxHeight = '';
            const height = menu.offsetHeight;
            const upward = height > below && above > below;
            menu.style.top = upward ? 'auto' : '';
            menu.style.bottom = upward ? 'calc(100% + 4px)' : '';
            menu.style.maxHeight = `${Math.max(0, Math.min(height, upward ? above : below))}px`;
        };

        place();
        window.addEventListener('resize', place);
        window.addEventListener('scroll', place, true);
        return () => {
            window.removeEventListener('resize', place);
            window.removeEventListener('scroll', place, true);
        };
    }, [open, autoPlacement]);

    // Close when clicking anywhere else.
    useEffect(() => {
        if (!open) return;
        const close = (event: PointerEvent) => {
            if (!root.current?.contains(event.target as Node)) setOpen(false);
        };
        document.addEventListener('pointerdown', close);
        return () => document.removeEventListener('pointerdown', close);
    }, [open]);

    useEffect(() => {
        if (!open) return;
        list.current?.focus({ preventScroll: autoPlacement });
        list.current?.querySelector(`[data-index="${active}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [open, active, autoPlacement]);

    function show() {
        if (disabled || options.length === 0) return;
        const current = options.findIndex((option) => option.value === value);
        setActive(current >= 0 ? current : Math.max(0, options.findIndex((option) => !option.disabled)));
        setOpen(true);
    }

    function choose(index: number) {
        const option = options[index];
        if (!option || option.disabled) return;
        onChange(option.value);
        setOpen(false);
        button.current?.focus();
    }

    function onButtonKey(event: KeyboardEvent) {
        if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) {
            event.preventDefault();
            show();
        }
    }

    function onListKey(event: KeyboardEvent) {
        // Arrow keys and Home/End skip disabled options.
        const enabled = options.flatMap((option, index) => (option.disabled ? [] : [index]));
        const first = enabled[0] ?? active;
        const last = enabled[enabled.length - 1] ?? active;
        const moves: Record<string, number> = {
            ArrowDown: enabled.find((index) => index > active) ?? last,
            ArrowUp: [...enabled].reverse().find((index) => index < active) ?? first,
            Home: first,
            End: last,
        };

        if (event.key in moves) {
            event.preventDefault();
            setActive(moves[event.key]);
        } else if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            choose(active);
        } else if (event.key === 'Escape') {
            // Close only the list, not a surrounding modal.
            event.preventDefault();
            event.stopPropagation();
            setOpen(false);
            button.current?.focus();
        } else if (event.key === 'Tab') {
            setOpen(false);
        } else if (event.key.length === 1) {
            // Jump to the next option starting with the typed letter.
            const letter = event.key.toLowerCase();
            const next = options.findIndex((option, index) => index > active && !option.disabled && option.label.toLowerCase().startsWith(letter));
            const wrapped = next >= 0 ? next : options.findIndex((option) => !option.disabled && option.label.toLowerCase().startsWith(letter));
            if (wrapped >= 0) setActive(wrapped);
        }
    }

    return <div ref={root} className="relative min-w-0">
        <button
            ref={button}
            type="button"
            className={'flex w-full cursor-pointer items-center justify-between gap-2 rounded-md border border-line bg-ink px-3 py-2 text-left text-text '
                + 'outline-none transition-colors hover:border-gold focus-visible:border-gold disabled:cursor-not-allowed disabled:opacity-60 '
                + 'disabled:hover:border-line aria-expanded:border-gold ' + className}
            disabled={disabled}
            aria-haspopup="listbox"
            aria-expanded={open}
            aria-controls={open ? listId : undefined}
            onClick={() => (open ? setOpen(false) : show())}
            onKeyDown={onButtonKey}
            {...props}
        >
            <span className={`truncate ${selected ? selected.labelClassName ?? '' : 'text-muted'}`}>{selected?.label ?? placeholder}{selected?.inlineDescription && <span className="font-body"> — {selected.inlineDescription}</span>}</span>
            <svg className={`size-4 shrink-0 text-gold transition-transform ${open ? 'rotate-180' : ''}`} viewBox="0 0 16 16" fill="none"
                stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                <path d="M4 6l4 4 4-4" />
            </svg>
        </button>
        {open && <ul
            ref={list}
            id={listId}
            role="listbox"
            tabIndex={-1}
            aria-activedescendant={`${listId}-${active}`}
            className="absolute inset-x-0 top-full z-30 mt-1 max-h-64 overflow-auto rounded-md border border-gold/60 bg-surface p-1 shadow-[0_10px_24px_rgba(0,0,0,0.6)] outline-none"
            onKeyDown={onListKey}
        >
            {options.map((option, index) => <li
                key={option.value}
                id={`${listId}-${index}`}
                data-index={index}
                role="option"
                aria-selected={option.value === value}
                aria-disabled={option.disabled || undefined}
                className={'flex cursor-pointer aria-disabled:cursor-not-allowed aria-disabled:opacity-50 items-center justify-between gap-2 rounded px-3 py-2 text-sm '
                    + (index === active ? 'bg-gold/15 text-text ' : 'text-muted ')
                    + 'aria-selected:font-semibold aria-selected:text-gold'}
                onPointerEnter={() => { if (!option.disabled) setActive(index); }}
                // preventDefault stops a wrapping <label> from re-clicking the trigger and reopening the list.
                onClick={(event) => { event.preventDefault(); choose(index); }}
            >
                <span className="min-w-0 wrap-anywhere">
                    <span className={option.labelClassName}>{option.label}{option.inlineDescription && <span className="font-body"> — {option.inlineDescription}</span>}</span>
                    {option.description && <span className="block font-body text-xs font-normal text-muted">{option.description}</span>}
                </span>
                {option.value === value && <span aria-hidden="true">✓</span>}
            </li>)}
        </ul>}
    </div>;
}
