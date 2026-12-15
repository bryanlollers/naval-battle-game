import type { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode, Ref } from 'react';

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

export const inputClass = 'w-full rounded-md border border-line bg-ink px-3 py-2 text-text outline-none focus:border-gold disabled:opacity-60';

export function Field({ label, ...props }: InputHTMLAttributes<HTMLInputElement> & { label: string }) {
    return <label className="grid gap-1 text-sm font-medium">
        {label}
        <input className={inputClass} {...props} />
    </label>;
}

export function Panel({ className = '', children, ...props }: { className?: string; children: ReactNode; 'aria-labelledby'?: string }) {
    return <section className={`rounded-lg border border-line bg-surface p-6 ${className}`} {...props}>{children}</section>;
}

export function AccountPanel({ children, ...props }: { children: ReactNode; 'aria-labelledby'?: string }) {
    return <Panel className="mx-auto mt-12 grid max-w-md gap-4" {...props}>{children}</Panel>;
}

export function ErrorText({ children }: { children: ReactNode }) {
    return <p className="text-sm text-danger" role="alert">{children}</p>;
}

export function NoticeText({ children }: { children: ReactNode }) {
    return <p className="text-sm text-success" role="status">{children}</p>;
}

export function Details({ items, columns = false }: { items: [string, ReactNode][]; columns?: boolean }) {
    return <dl className={columns ? 'grid grid-cols-2 gap-2 sm:grid-cols-3' : 'grid gap-2'}>
        {items.map(([label, value]) => <div key={label} className="rounded-md border border-line bg-ink px-3 py-2">
            <dt className="text-xs uppercase tracking-wider text-muted">{label}</dt>
            <dd className="font-semibold">{value}</dd>
        </div>)}
    </dl>;
}
