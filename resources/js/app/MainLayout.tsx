import type { ReactNode, Ref } from 'react';
import { Link, NavLink } from 'react-router';
import { SignOut } from '../features/auth/SignOut';

interface MainLayoutProps {
    /** Show the links to the docks pages. */
    showNavigation: boolean;
    /** Show the sign-out button; called after signing out. */
    onSignOut?: () => Promise<void>;
    children: ReactNode;
    contentRef: Ref<HTMLElement>;
}

const navLinkClass = ({ isActive }: { isActive: boolean }) => 'rounded-md px-3 py-2 text-sm font-semibold no-underline hover:no-underline '
    + (isActive ? 'bg-gold/15 text-gold' : 'text-muted hover:bg-raised hover:text-text');

export function MainLayout({ showNavigation, onSignOut, children, contentRef }: MainLayoutProps) {
    return <div className="mx-auto grid max-w-6xl gap-6 px-4 py-6 md:grid-cols-[12rem_minmax(0,1fr)]">
        <aside className="flex flex-wrap items-center gap-x-4 gap-y-3 md:sticky md:top-6 md:flex-col md:items-stretch md:self-start">
            <Link className="font-display text-lg font-bold text-gold no-underline hover:no-underline" to="/">Naval Battle</Link>
            {showNavigation && <nav className="flex flex-wrap gap-2 md:flex-col" aria-label="Main navigation">
                <NavLink to="/docks" end className={navLinkClass}>Docks</NavLink>
                <NavLink to="/ships" end className={navLinkClass}>Ships</NavLink>
                <NavLink to="/fleet" end className={navLinkClass}>Fleet</NavLink>
                <NavLink to="/weapons" end className={navLinkClass}>Weapons</NavLink>
                <NavLink to="/shipyard" end className={navLinkClass}>Shipyard</NavLink>
                <NavLink to="/foundry" end className={navLinkClass}>Foundry</NavLink>
                <NavLink to="/quarters" end className={navLinkClass}>Captain’s Quarters</NavLink>
            </nav>}
            {onSignOut && <div className="ml-auto md:ml-0"><SignOut onComplete={onSignOut} /></div>}
        </aside>
        <main ref={contentRef} tabIndex={-1} className="min-w-0 outline-none">
            {children}
        </main>
    </div>;
}
