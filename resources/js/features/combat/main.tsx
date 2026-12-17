import { useEffect, useState } from 'react';
import { Anchor } from 'lucide-react';
import { mountApp } from '../../shared/mountApp';
import { useMusic } from '../../shared/music';
import { errorMessage, request } from '../../shared/request';
import { Button, ErrorText, SwapLabel } from '../../shared/ui';
import { chooseBackground } from './backgrounds';
import { BattleSetup } from './BattleSetup';
import { Encounter } from './BattlePage';
import { loadCatalog } from './catalog';
import type { Catalog } from './catalog';
import { battleRequest, loadConfig, saveConfig } from './config';
import type { BattleConfig } from './config';
import { withBossSkills } from './serverBattle';
import type { ServerBattle } from './serverBattle';
import '../../../css/app.css';

const label = 'text-[.72rem] font-bold uppercase tracking-[.12em]';

/**
 * The combat simulator: battles from a free configuration, resolved by the server's CombatEngine with the game's enemy
 * AI, boss fleets and level gaps, and played on the game's battle screen. Nothing is saved to any player.
 */
function CombatPage() {
    const [catalog, setCatalog] = useState<Catalog | null>(null);
    const [error, setError] = useState('');
    useMusic('battle');

    useEffect(() => {
        const controller = new AbortController();
        loadCatalog(controller.signal)
            .then((result) => { if (!controller.signal.aborted) setCatalog(result); })
            .catch((failure: unknown) => { if (!controller.signal.aborted) setError(errorMessage(failure)); });
        return () => controller.abort();
    }, []);

    return (
        <main className="mx-auto max-w-[1520px] px-8 pb-9 max-[820px]:px-3.5 max-[510px]:px-2">
            <header className="flex items-center justify-between gap-4 py-4 max-[510px]:px-1">
                <span className="flex items-center font-display text-lg font-bold text-gold">
                    <span className="mr-2 inline-grid size-8 place-items-center border border-brass bg-raised" aria-hidden="true"><Anchor className="size-4" /></span> Naval Battle
                </span>
                <span className={`${label} text-right text-muted`}>Combat Simulator</span>
            </header>
            {error ? <ErrorText>{error}</ErrorText>
                : catalog ? <Simulator catalog={catalog} />
                : <p className="text-muted" role="status">Preparing the battle…</p>}
        </main>
    );
}

function Simulator({ catalog }: { catalog: Catalog }) {
    const [config, setConfig] = useState(() => loadConfig(catalog));
    const [battle, setBattle] = useState<ServerBattle | null>(null);
    // Remounts the battle screen for each new battle.
    const [battleKey, setBattleKey] = useState(0);
    const [configuring, setConfiguring] = useState(false);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');

    async function start(next: BattleConfig = config) {
        setPending(true);
        setError('');
        try {
            const started = await request<ServerBattle>('/combat/battle', { method: 'POST', data: battleRequest(next) });
            setBattle(started);
            setBattleKey((key) => key + 1);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    // Open on a battle from the saved configuration.
    useEffect(() => { void start(); }, []);

    function apply(next: BattleConfig) {
        saveConfig(next);
        setConfig(next);
        setConfiguring(false);
        void start(next);
    }

    const controls = <>
        <Button className="whitespace-nowrap text-[.82rem]" aria-expanded={configuring} onClick={() => setConfiguring((value) => !value)}>Configure Battle</Button>
        <Button className="whitespace-nowrap text-[.82rem]" disabled={pending} onClick={() => void start()}><SwapLabel current={pending ? 'Restarting…' : 'Restart Battle'} labels={['Restart Battle', 'Restarting…']} /></Button>
    </>;

    return <>
        {configuring && <div className="my-4">
            <BattleSetup catalog={catalog} config={config} onApply={apply} onCancel={() => setConfiguring(false)} />
        </div>}
        {error && <div className="mb-3 flex flex-wrap items-center gap-3" role="alert">
            <ErrorText>{error}</ErrorText>
            <Button disabled={pending} onClick={() => void start()}>Try Again</Button>
        </div>}
        {/* Hidden, not unmounted, while configuring so the battle keeps its state. */}
        {battle ? <div className={configuring ? 'hidden' : ''}>
            <Encounter key={battleKey} catalog={withBossSkills(catalog, battle)} initial={battle} url="/combat/battle" practice
                background={config.bossId === null ? chooseBackground(config.background) : undefined} onExit={() => void start()}>
                {controls}
            </Encounter>
        </div> : !error && <p className="text-muted" role="status">Preparing the battle…</p>}
    </>;
}

mountApp('app', <CombatPage />);
