import type { ReactNode, Ref } from 'react';

interface AccountLayoutProps {
    children: ReactNode;
    contentRef: Ref<HTMLElement>;
}

/** Layout for pages before the game starts (sign in, sign up, onboarding): the game title above the page, no sidebar. */
export function AccountLayout({ children, contentRef }: AccountLayoutProps) {
    return <main ref={contentRef} tabIndex={-1} className="mx-auto grid w-full max-w-6xl gap-6 px-4 pt-12 pb-6 outline-none">
        <p className="text-center font-display text-3xl font-bold text-gold">Naval Battle</p>
        {children}
    </main>;
}
