import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { BrowserRouter, Navigate, Route, Routes, useLocation, useNavigationType } from 'react-router';
import { SignInPage } from '../features/auth/sign-in/SignInPage';
import { SignUpPage } from '../features/auth/sign-up/SignUpPage';
import { Onboarding } from '../features/onboarding/Onboarding';
import { mountApp } from '../shared/mountApp';
import { useMusic } from '../shared/music';
import { errorMessage, onSessionChange, prefetch, request } from '../shared/request';
import { clearChallengesCache } from '../features/challenges/ChallengesPage';
import { clearExplorationCache } from '../features/exploration/ExplorationPage';
import { TavernPage } from '../features/tavern/TavernPage';
import { BattleRoute, ChallengesRoute, ExpeditionRoute, PortRoute, FleetRoute, FoundryRoute, ExplorationRoute, GameLayout, QuartersRoute, SettingsRoute, ShipsRoute, ShipyardRoute, WeaponsRoute } from './GameRoutes';
import { AccountLayout } from './AccountLayout';
import { ErrorPage } from './ErrorPage';
import { MainLayout } from './MainLayout';
import { AccountPanel, Button, ErrorText } from '../shared/ui';
import '../../css/app.css';

type SessionState = 'guest' | 'onboarding' | 'ready';

if (!['/sign-in', '/sign-up', '/onboarding'].includes(window.location.pathname)) {
    prefetch('/api/game');
    if (window.location.pathname === '/exploration') {
        prefetch('/api/world');
        prefetch('/api/exploration');
    }
    if (window.location.pathname === '/challenges') {
        prefetch('/api/challenges/roster');
        prefetch('/api/challenges');
    }
}

const destination: Record<SessionState, string> = {
    guest: '/sign-in',
    onboarding: '/onboarding',
    ready: '/port',
};

const titles: Record<string, string> = {
    '/sign-in': 'Sign in',
    '/sign-up': 'Sign up',
    '/onboarding': 'Create your player',
    '/port': 'Port',
    '/ships': 'Ship management',
    '/fleet': 'Fleet management',
    '/weapons': 'Weapons management',
    '/shipyard': 'Shipyard',
    '/quarters': 'Captain’s quarters',
    '/exploration': 'Exploration',
    '/tavern': 'Tavern',
    '/challenges': 'Faction challenge',
    '/expedition': 'The Endless Voyage',
    '/battle': 'Battle',
    '/settings': 'Settings',
};

function App() {
    const [session, setSession] = useState<SessionState | null>(null);
    const [error, setError] = useState('');
    const activeCheck = useRef<AbortController | null>(null);
    const main = useRef<HTMLElement>(null);
    const { pathname } = useLocation();
    const inBattle = pathname === '/battle' && session === 'ready';
    const [wasInBattle, setWasInBattle] = useState(false);
    useLayoutEffect(() => setWasInBattle(inBattle), [inBattle]);
    const navigationType = useNavigationType();
    // Music only plays for a signed-in player.
    useMusic(!session || session === 'guest' ? null : pathname === '/battle' ? 'battle' : 'background');

    const refresh = useCallback(async () => {
        activeCheck.current?.abort();
        const controller = new AbortController();
        activeCheck.current = controller;
        setError('');

        try {
            const result = await request<{ state: SessionState }>('/session', { signal: controller.signal });
            if (controller.signal.aborted) return;
            if (result.state !== 'ready') {
                clearExplorationCache();
                clearChallengesCache();
            }
            setSession(result.state);
        } catch (failure) {
            if (!controller.signal.aborted) setError(errorMessage(failure));
        }
    }, []);

    useEffect(() => {
        const unsubscribe = onSessionChange(() => void refresh());
        void refresh();

        return () => {
            unsubscribe();
            activeCheck.current?.abort();
        };
    }, [refresh]);

    useEffect(() => {
        document.title = titles[pathname] ? titles[pathname] + ' · Naval Battle' : 'Naval Battle';
        if (session && pathname !== '/') main.current?.focus({ preventScroll: true });
    }, [pathname, session]);

    useLayoutEffect(() => {
        if (navigationType !== 'POP') window.scrollTo(0, 0);
    }, [pathname, navigationType]);

    const content = error ? <AccountPanel>
        <ErrorText>{error}</ErrorText>
        <Button onClick={() => void refresh()}>Try Again</Button>
    </AccountPanel> : !session ? <p className="text-center text-muted" role="status">Checking your session…</p> : <Routes>
        <Route path="/" element={<Navigate to={destination[session]} replace />} />
        <Route path="/sign-in" element={session === 'guest' ? <SignInPage onComplete={refresh} /> : <Navigate to={destination[session]} replace />} />
        <Route path="/sign-up" element={session === 'guest' ? <SignUpPage onComplete={refresh} /> : <Navigate to={destination[session]} replace />} />
        <Route path="/onboarding" element={session === 'onboarding' ? <Onboarding onComplete={refresh} onSignOut={refresh} /> : <Navigate to={destination[session]} replace />} />
        <Route element={session === 'ready' ? <GameLayout key={inBattle ? 'battle' : 'game'} returningFromBattle={wasInBattle && !inBattle} /> : <Navigate to={destination[session]} replace />}>
            <Route path="/port" element={<PortRoute />} />
            <Route path="/ships" element={<ShipsRoute />} />
            <Route path="/fleet" element={<FleetRoute />} />
            <Route path="/weapons" element={<WeaponsRoute />} />
            <Route path="/shipyard" element={<ShipyardRoute />} />
            <Route path="/foundry" element={<FoundryRoute />} />
            <Route path="/quarters" element={<QuartersRoute />} />
            <Route path="/exploration" element={<ExplorationRoute />} />
            <Route path="/tavern" element={<TavernPage />} />
            <Route path="/challenges" element={<ChallengesRoute />} />
            <Route path="/expedition" element={<ExpeditionRoute />} />
            <Route path="/battle" element={<BattleRoute />} />
            <Route path="/settings" element={<SettingsRoute />} />
        </Route>
        <Route path="*" element={<ErrorPage status={404} />} />
    </Routes>;

    // Pages before the game starts (sign in, sign up, onboarding) have no sidebar.
    if (session !== 'ready') {
        return <AccountLayout contentRef={main}>{content}</AccountLayout>;
    }

    return <MainLayout showNavigation onSignOut={refresh} contentRef={main}>
        {content}
    </MainLayout>;
}

mountApp('app', <BrowserRouter><App /></BrowserRouter>);
