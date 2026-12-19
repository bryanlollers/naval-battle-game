import { useCallback, useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '../../shared/ConfirmDialog';
import { showNotice } from '../../shared/notice';
import { errorMessage, request } from '../../shared/request';
import { Button, ErrorText, Panel, SwapLabel, insetPanel } from '../../shared/ui';
import { ExpeditionFleet, SkillPicker } from './ExpeditionFleet';
import { ExpeditionMap } from './ExpeditionMap';
import type { EnemyBonusEffect, EventOutcome, Expedition, ExpeditionState, PartId } from './expeditionData';
import { afloat, currentNode, enemyBonusLabels, enemyEffectLines, nodeLabels, phaseLabels } from './expeditionData';
import { Harbor, RewardChoice, Shop } from './RewardChoice';
import { StopModal } from './StopModal';
import type { OfferAnswer } from './RewardChoice';
import { UpgradePanel } from './UpgradePanel';
import type { UpgradeAllocation } from './UpgradePanel';
import { VoyageBuilder } from './VoyageBuilder';

const outcomeText: Record<Expedition['status'], string> = {
    active: 'Under way',
    lost: 'Voyage lost',
    abandoned: 'Voyage abandoned',
};

export function ExpeditionPage({ onBattle }: { onBattle: (battleId: number) => void }) {
    const [state, setState] = useState<ExpeditionState | null>(null);
    const [error, setError] = useState('');
    const [pending, setPending] = useState(false);
    const [abandoning, setAbandoning] = useState(false);
    const [closedKey, setClosedKey] = useState<string | null>(null);
    const [tab, setTab] = useState<'voyage' | 'skills' | 'upgrades'>('voyage');

    useEffect(() => {
        const controller = new AbortController();
        request<ExpeditionState>('/api/expedition', { signal: controller.signal })
            .then(setState)
            .catch((err: unknown) => { if (!controller.signal.aborted) setError(errorMessage(err)); });
        return () => controller.abort();
    }, []);

    const stateRef = useRef(state);
    stateRef.current = state;

    const send = useCallback(async (url: string, method: 'POST' | 'PUT' | 'DELETE', data?: object) => {
        setPending(true);
        setError('');
        try {
            const next = await request<ExpeditionState>(url, { method, data });
            const previous = stateRef.current;
            const before = previous?.expedition?.status === 'active' ? previous.expedition.upgradePoints : null;
            const after = next.expedition?.status === 'active' ? next.expedition.upgradePoints : null;
            setState(next);
            if (before !== null && after !== null && after > before) {
                showNotice(`You earned ${after - before} upgrade ${after - before === 1 ? 'point' : 'points'}.`);
            }
            return true;
        } catch (err) {
            setError(errorMessage(err));
            return false;
        } finally {
            setPending(false);
        }
    }, []);

    const setSail = async () => {
        const { battleId } = await request<{ battleId: number }>('/api/expedition/battle', { method: 'POST' });
        onBattle(battleId);
    };

    if (!state) {
        return <Panel loading={error ? null : 'Loading the voyage…'}>{error ? <ErrorText>{error}</ErrorText> : null}</Panel>;
    }

    const expedition = state.expedition;
    const active = expedition?.status === 'active' ? expedition : null;
    const activeNode = active && active.activeBattleId === null ? currentNode(active) : null;
    const offerNode = activeNode?.offer && !activeNode.offer.resolved && activeNode.type !== 'shop' ? activeNode : null;
    const shopNode = activeNode?.type === 'shop' && activeNode.state === 'active' ? activeNode : null;
    const reopenable = activeNode !== null && activeNode.state === 'active' && (activeNode.type !== 'event' || offerNode !== null);
    const modalOpen = reopenable && closedKey !== activeNode.key;
    const closeModal = () => setClosedKey(activeNode?.key ?? null);

    return <Panel className="grid gap-6">
        {!active && <>
            {expedition && <Summary expedition={expedition} />}
            <VoyageBuilder state={state} pending={pending} onStart={async (ships, skillId) => {
                if (await send('/api/expedition', 'POST', { ships, skillId })) showNotice('The voyage begins.');
            }} />
            <ErrorText>{error}</ErrorText>
        </>}
        {active && <>
            <header>
                <dl className="grid grid-cols-2 gap-2 sm:grid-cols-5">
                    <Stat label="Act" value={`${active.act} — ${phaseLabels[active.phase]}`} />
                    <Stat label="Fleet level" value={`${active.level}`} />
                    <Stat label="Voyage points" value={`${active.upgradePoints}`} highlight={active.upgradePoints > 0} />
                    <Stat label="Doubloons" value={active.currency.toLocaleString()} />
                    <Stat label="Battles won" value={`${active.battlesWon}`} />
                </dl>
            </header>
            <ErrorText>{error}</ErrorText>
            {modalOpen && offerNode && <RewardChoice key={offerNode.key} state={state} expedition={active} node={offerNode} pending={pending}
                onResolve={(answer: OfferAnswer) => void send('/api/expedition/offer', 'POST', answer)} onClose={closeModal} />}
            {modalOpen && shopNode && <Shop key={shopNode.key} state={state} expedition={active} node={shopNode} pending={pending}
                onBuy={({ choiceId, shipId, replaceShipId }: OfferAnswer) => void send('/api/expedition/shop', 'POST', { itemId: choiceId, shipId, replaceShipId })}
                onLeave={() => void send('/api/expedition/shop/leave', 'POST')} onClose={closeModal} />}
            <div role="tablist" aria-label="Voyage sections" className="flex gap-2 border-b border-line pb-3">
                {([['voyage', 'Voyage'], ['skills', 'Skills'], ['upgrades', `Upgrades (${active.upgradePoints})`]] as const).map(([id, label]) =>
                    <Button key={id} role="tab" id={`voyage-tab-${id}`} aria-selected={tab === id} aria-controls={`voyage-panel-${id}`}
                        className={`aria-selected:border-gold aria-selected:bg-gold/15 ${id === 'upgrades' && active.upgradePoints > 0 ? 'text-gold' : ''}`}
                        onClick={() => setTab(id)}>{label}</Button>)}
            </div>
            <div role="tabpanel" id={`voyage-panel-${tab}`} aria-labelledby={`voyage-tab-${tab}`}>
                {tab === 'voyage' ? <div className="grid gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                    <div className="grid content-start gap-6">
                        <ExpeditionMap nodes={active.nodes} pending={pending} canSelect={canSelect(active)}
                            reopenKey={reopenable && !modalOpen ? activeNode.key : null} onReopen={() => setClosedKey(null)}
                            onSelect={(key) => void send(`/api/expedition/nodes/${key}`, 'POST')} />
                        {reopenable && !modalOpen && <p className="text-muted" role="status">
                            {offerNode && activeNode.type !== 'treasure' && activeNode.type !== 'event' ? 'Your spoils are waiting.' : `Your course is set for the ${nodeLabels[activeNode.type].toLowerCase()}.`}
                            {' '}Click the glowing stop on the chart to continue.
                        </p>}
                        {!offerNode && !shopNode && <Encounter state={state} expedition={active} pending={pending} open={modalOpen} onClose={closeModal} onSetSail={setSail} onBattle={onBattle} onUpgrades={() => { closeModal(); setTab('upgrades'); }}
                            onHarbor={(shipId: number | null, part: PartId | null) => void send('/api/expedition/harbor', 'POST', { shipId, part })} />}
                    </div>
                    <ExpeditionFleet state={state} expedition={active} locked={active.activeBattleId !== null} pending={pending}
                        onLoadout={(formation, skillIds) => void send('/api/expedition/loadout', 'PUT', { formation, skillIds })}
                        onSwap={(shipId, weaponId) => void send(`/api/expedition/ships/${shipId}/weapon`, 'PUT', { weaponId })}
                        onDiscard={(weaponId) => void send(`/api/expedition/weapons/${weaponId}`, 'DELETE')} />
                </div>
                    : tab === 'skills' ? <SkillPicker state={state} expedition={active} disabled={pending || active.activeBattleId !== null}
                        onSave={(skillIds) => void send('/api/expedition/loadout', 'PUT', { formation: afloat(active).map((ship) => ship.id), skillIds })} />
                    : <UpgradePanel key={active.upgradePoints} state={state} expedition={active} pending={pending} locked={active.activeBattleId !== null}
                        onApply={async (allocations: UpgradeAllocation[], statAllocations) => {
                            if (await send('/api/expedition/upgrades', 'POST', { allocations, statAllocations })) showNotice('Upgrades applied.');
                        }} />}
            </div>
            <footer className="flex justify-end border-t border-line/50 pt-4">
                <Button variant="confirm" disabled={pending || active.activeBattleId !== null} onClick={() => setAbandoning(true)}>Abandon Voyage</Button>
            </footer>
        </>}
        {abandoning && <ConfirmDialog title="Abandon the Voyage?" confirmLabel="Abandon" pendingLabel="Abandoning…" destructive
            onClose={() => setAbandoning(false)}
            onConfirm={async () => {
                setState(await request<ExpeditionState>('/api/expedition', { method: 'DELETE' }));
                setAbandoning(false);
            }}>
            <p>Your temporary fleet, its hold and every reward gathered on this voyage will be lost. Your harbor fleet is unaffected.</p>
        </ConfirmDialog>}
    </Panel>;
}

const canSelect = (expedition: Expedition) => {
    const node = currentNode(expedition);
    return expedition.activeBattleId === null && (node === null || node.state === 'completed');
};

const eventMessage = (outcome: EventOutcome, currency: number, percent: number) => ({
    windfall: `A drifting chest bobs alongside. Your crew hauls in ${currency.toLocaleString()} doubloons.`,
    storm: `A squall tears through the fleet. Every ship loses ${percent}% of its hull, but none are lost.`,
    salvage: 'Your crew picks through the wreckage of a lost ship.',
})[outcome];

function Stat({ label, value, highlight = false }: { label: string; value: string; highlight?: boolean }) {
    return <div className={`grid gap-0.5 rounded-lg bg-deep px-3 py-1.5 ${highlight ? 'ring-1 ring-gold' : ''} ${insetPanel}`}>
        <dt className="text-[0.65rem] font-semibold tracking-widest text-muted uppercase">{label}</dt>
        <dd className="font-display text-lg text-gold">{value}</dd>
    </div>;
}

function Encounter({ state, expedition, pending, open, onClose, onSetSail, onBattle, onUpgrades, onHarbor }: {
    state: ExpeditionState;
    expedition: Expedition;
    pending: boolean;
    open: boolean;
    onClose: () => void;
    onSetSail: () => Promise<void>;
    onBattle: (battleId: number) => void;
    onUpgrades: () => void;
    onHarbor: (shipId: number | null, part: PartId | null) => void;
}) {
    const node = currentNode(expedition);

    if (expedition.activeBattleId !== null) {
        return <section className="grid gap-2">
            <p>A battle is under way.</p>
            <Button variant="primary" className="justify-self-start" onClick={() => onBattle(expedition.activeBattleId as number)}>Resume Battle</Button>
        </section>;
    }

    if (node === null || node.state === 'completed') {
        return <div className="grid gap-1">
            {node?.event && <p>{eventMessage(node.event.outcome, node.currencyReward, node.event.percent ?? 0)}</p>}
            <p className="text-muted">The sea lies open. Choose your next destination on the chart.</p>
        </div>;
    }

    if (!open) {
        return null;
    }

    if (node.type === 'repair') {
        return <Harbor key={node.key} state={state} expedition={expedition} pending={pending} onUse={onHarbor} onClose={onClose} />;
    }

    const encounter = node.encounter;
    return <EngageDialog title={nodeLabels[node.type]} upgradePoints={expedition.upgradePoints} onEngage={onSetSail} onUpgrades={onUpgrades} onClose={onClose}>
        <p className="text-muted">
            {encounter?.name ? `${encounter.name} bars the way` : 'Enemy sails on the horizon'}
            {encounter?.ships ? ` with ${encounter.ships === 1 ? 'one ship' : `${encounter.ships} ships`}.` : '.'}
            {' '}Damage your fleet takes carries over to the next encounter.
        </p>
        {encounter && encounter.bonusEffects.length > 0 && <EnemyBonuses effects={encounter.bonusEffects} />}
    </EngageDialog>;
}

function EnemyBonuses({ effects }: { effects: EnemyBonusEffect[] }) {
    return <dl className={`grid gap-3 rounded-xl bg-deep p-3 text-sm ${insetPanel}`}>
        {effects.map(effect => <div key={`${effect.kind}-${effect.id}`}>
            <dt className="text-muted">{effect.kind === 'specialization' ? 'Specialization' : 'Fleet modifier'}</dt>
            <dd className="font-semibold text-gold">{enemyBonusLabels[effect.id] ?? effect.id}</dd>
            {enemyEffectLines(effect.effects).map(line => <dd key={line}>{line}</dd>)}
        </div>)}
    </dl>;
}

function EngageDialog({ title, upgradePoints, onEngage, onUpgrades, onClose, children }: {
    title: string;
    upgradePoints: number;
    onEngage: () => Promise<void>;
    onUpgrades: () => void;
    onClose: () => void;
    children: ReactNode;
}) {
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');

    const engage = async () => {
        setPending(true);
        setError('');
        try {
            await onEngage();
        } catch (err) {
            setError(errorMessage(err));
            setPending(false);
        }
    };

    return <StopModal id="voyage-encounter-heading" title={title} onClose={onClose}>
        {children}
        {error && <ErrorText>{error}</ErrorText>}
        {upgradePoints > 0 && <p className="text-sm text-gold">You have {upgradePoints} unused upgrade {upgradePoints === 1 ? 'point' : 'points'}.</p>}
        <div className="flex justify-end gap-2">
            {upgradePoints > 0 && <Button disabled={pending} onClick={onUpgrades}>Spend Voyage Points</Button>}
            <Button variant="primary" disabled={pending} onClick={() => void engage()}>
                <SwapLabel current={pending ? 'Setting Sail…' : 'Engage'} labels={['Engage', 'Setting Sail…']} />
            </Button>
        </div>
    </StopModal>;
}

function Summary({ expedition }: { expedition: Expedition }) {
    return <section aria-labelledby="voyage-summary-heading" className={`grid gap-2 rounded-xl bg-deep p-4 ${insetPanel}`}>
        <h2 id="voyage-summary-heading" className="font-display text-2xl text-gold">{outcomeText[expedition.status]}</h2>
        <p className="text-muted">
            Your voyage reached act {expedition.act} at fleet level {expedition.level} and won {expedition.battlesWon} {expedition.battlesWon === 1 ? 'battle' : 'battles'},
            {' '}ending with {expedition.ships.filter((ship) => !ship.sunk).length} {expedition.ships.filter((ship) => !ship.sunk).length === 1 ? 'ship' : 'ships'} afloat
            {' '}and {expedition.currency.toLocaleString()} doubloons.
        </p>
    </section>;
}
