import { useState, type ReactNode, type Ref } from 'react';
import { Link, NavLink, useLocation } from 'react-router';
import { MuteButton } from '../shared/MuteButton';
import { NoticeToasts } from '../shared/notice';
import { SettingsButton } from '../shared/SettingsButton';
import { SignOut } from '../shared/SignOut';

interface MainLayoutProps {
    /** Show the links to the port pages. */
    showNavigation: boolean;
    /** Show the sign-out button; called after signing out. */
    onSignOut?: () => Promise<void>;
    children: ReactNode;
    contentRef: Ref<HTMLElement>;
}

const navLinkClass = ({ isActive }: { isActive: boolean }) => 'border-b border-brass/40 px-3 py-2.5 font-display text-sm font-semibold uppercase tracking-[0.12em] no-underline transition-colors last:border-b-0 hover:no-underline '
    + (isActive ? 'bg-gold/12 text-gold-light shadow-[inset_3px_0_0_var(--color-gold)]' : 'text-text/85 hover:bg-gold/6 hover:text-gold');

/** Pages of the game modes reached from the Tavern. */
const tavernModePaths = ['/challenges'];

export function MainLayout({ showNavigation, onSignOut, children, contentRef }: MainLayoutProps) {
    const [menuOpen, setMenuOpen] = useState(false);
    const hasMenu = showNavigation || onSignOut !== undefined;
    // A battle fills the screen: no sidebar.
    const { pathname } = useLocation();
    const inBattle = pathname === '/battle';
    const tavernMode = tavernModePaths.includes(pathname);

    if (inBattle) {
        return <div>
            <main ref={contentRef} tabIndex={-1} className="mx-auto w-full min-w-0 max-w-7xl px-4 py-6 outline-none">
                {children}
            </main>
            <NoticeToasts />
        </div>;
    }

    return <div className="grid md:grid-cols-[16.25rem_minmax(0,1fr)]">
        {menuOpen && <div className="fixed inset-0 z-[5] bg-black/50 md:hidden" aria-hidden="true" onClick={() => setMenuOpen(false)} />}
        <aside className="sticky top-0 z-10 flex border-0 border-transparent [border-image:var(--frame-panel)_200_round] md:border-r-[28px] flex-col gap-3 bg-[linear-gradient(rgba(0,0,0,0.45),rgba(0,0,0,0.45)),url('/textures/sidebar-wood.jpg')] bg-cover bg-center px-4 py-4 shadow-[6px_0_10px_rgba(0,0,0,0.5),16px_0_40px_rgba(0,0,0,0.55)] md:sticky md:top-0 md:h-screen md:self-start md:py-6">
            <div className="flex items-center justify-between gap-4">
                <Link className="flex items-center gap-2 whitespace-nowrap font-display text-lg font-bold text-gold no-underline hover:no-underline" to="/">
                    <img src="/brand/logo.webp" alt="" className="size-10 shrink-0 object-contain" />Naval Battle
                </Link>
                {hasMenu && <button
                    type="button"
                    className="rounded-md p-2 text-muted hover:bg-raised hover:text-text md:hidden"
                    aria-label={menuOpen ? 'Close menu' : 'Open menu'}
                    aria-expanded={menuOpen}
                    aria-controls="main-menu"
                    onClick={() => setMenuOpen(open => !open)}
                >
                    <svg className="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
                        {menuOpen
                            ? <path d="M6 6l12 12M18 6L6 18" />
                            : <path d="M4 7h16M4 12h16M4 17h16" />}
                    </svg>
                </button>}
            </div>
            {hasMenu && <div
                id="main-menu"
                className={`absolute inset-x-0 top-full flex flex-col gap-3 bg-[linear-gradient(rgba(0,0,0,0.6),rgba(0,0,0,0.6)),url('/textures/sidebar-wood.jpg')] bg-cover bg-center px-4 pt-3 pb-4 shadow-[0_12px_24px_rgba(0,0,0,0.6)] transition duration-200 ease-out md:visible md:static md:translate-y-0 md:bg-none md:p-0 md:opacity-100 md:flex-1 md:shadow-none ${menuOpen ? 'visible translate-y-0 opacity-100' : 'invisible -translate-y-2 opacity-0'}`}
            >
                {showNavigation && <nav className="-mx-4 flex flex-col md:-mr-[calc(1rem+22px)]" aria-label="Main navigation" onClick={() => setMenuOpen(false)}>
                    <NavLink to="/port" end className={navLinkClass}>Port</NavLink>
                    <NavLink to="/exploration" end className={navLinkClass}>Exploration</NavLink>
                    <NavLink to="/ships" end className={navLinkClass}>Ships</NavLink>
                    <NavLink to="/fleet" end className={navLinkClass}>Fleet</NavLink>
                    <NavLink to="/weapons" end className={navLinkClass}>Weapons</NavLink>
                    <NavLink to="/shipyard" end className={navLinkClass}>Shipyard</NavLink>
                    <NavLink to="/foundry" end className={navLinkClass}>Foundry</NavLink>
                    <NavLink to="/quarters" end className={navLinkClass}>Captain’s Quarters</NavLink>
                    {/* The Tavern's game modes keep its link highlighted. */}
                    <NavLink to="/tavern" end className={({ isActive }) => navLinkClass({ isActive: isActive || tavernMode })}>Tavern</NavLink>
                </nav>}
                {onSignOut && <div className="flex items-center gap-2 md:mt-auto"><SignOut onComplete={onSignOut} /><MuteButton /><SettingsButton /></div>}
            </div>}
        </aside>
        <main ref={contentRef} tabIndex={-1} className="mx-auto w-full min-w-0 max-w-6xl px-4 py-6 outline-none">
            {children}
        </main>
        <NoticeToasts />
    </div>;
}
