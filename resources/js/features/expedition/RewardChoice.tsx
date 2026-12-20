import { useState } from 'react';
import { Select } from '../../shared/Select';
import { Button, insetPanel, SwapLabel } from '../../shared/ui';
import type { Expedition, ExpeditionNode, ExpeditionState, PartId, RewardChoice as Choice } from './expeditionData';
import { afloat, describeChoice, partIds, partLabels } from './expeditionData';
import { StopModal } from './StopModal';

export interface OfferAnswer {
    choiceId: string | null;
    shipId: number | null;
    replaceShipId: number | null;
}

const rewardTitles: Partial<Record<ExpeditionNode['type'], string>> = { treasure: 'Buried Treasure', event: 'Drifting Salvage', boss: 'Act Cleared' };

export function RewardChoice({ state, expedition, node, pending, onResolve, onClose }: {
    state: ExpeditionState;
    expedition: Expedition;
    node: ExpeditionNode;
    pending: boolean;
    onResolve: (answer: OfferAnswer) => void;
    onClose: () => void;
}) {
    const [choiceId, setChoiceId] = useState<string | null>(null);
    const [shipId, setShipId] = useState('');
    const ships = afloat(expedition);
    const choice = node.offer?.choices.find((option) => option.id === choiceId) ?? null;
    const target = targetOf(choice, ships.length >= state.maxShips);
    const ready = choice !== null && (target !== 'ship' && target !== 'replace' || shipId !== '');

    return <StopModal id="voyage-reward-heading" title={rewardTitles[node.type] ?? 'Spoils of Victory'} onClose={onClose}>
        <p className="text-sm text-muted">{node.currencyReward > 0 ? `+${node.currencyReward.toLocaleString()} doubloons. ` : ''}Choose one reward, or skip.</p>
        <ul className="grid gap-2">
            {node.offer?.choices.map((option) => {
                const { title, detail } = describeChoice(option, state);
                return <li key={option.id}>
                    <button type="button" aria-pressed={option.id === choiceId} onClick={() => { setChoiceId(option.id); setShipId(''); }}
                        className={`grid size-full cursor-pointer content-start gap-1 rounded-lg border-2 bg-deep p-3 text-left ${insetPanel} ${option.id === choiceId ? 'border-gold' : 'border-transparent hover:border-line'}`}>
                        <span className="font-semibold text-gold">{title}</span>
                        <span className="text-sm text-muted">{detail}</span>
                    </button>
                </li>;
            })}
        </ul>
        {choice && <ShipTarget choice={choice} target={target} ships={ships} shipId={shipId} onChange={setShipId} />}
        <div className="flex flex-wrap justify-end gap-2">
            <Button disabled={pending} onClick={() => onResolve({ choiceId: null, shipId: null, replaceShipId: null })}>Skip</Button>
            <Button variant="primary" disabled={!ready || pending} onClick={() => onResolve(answerFor(choiceId, target, shipId))}><SwapLabel current={pending ? 'Claiming…' : 'Claim Reward'} labels={['Claim Reward', 'Claiming…']} /></Button>
        </div>
    </StopModal>;
}

export function Shop({ state, expedition, node, pending, onBuy, onLeave, onClose }: {
    state: ExpeditionState;
    expedition: Expedition;
    node: ExpeditionNode;
    pending: boolean;
    onBuy: (answer: OfferAnswer) => void;
    onLeave: () => void;
    onClose: () => void;
}) {
    const [itemId, setItemId] = useState<string | null>(null);
    const [shipId, setShipId] = useState('');
    const [action, setAction] = useState<'buy' | 'leave' | null>(null);
    const ships = afloat(expedition);
    const item = node.offer?.choices.find((option) => option.id === itemId && !option.sold) ?? null;
    const target = targetOf(item, ships.length >= state.maxShips);
    const affordable = item !== null && (item.price ?? 0) <= expedition.currency;
    const ready = affordable && (target !== 'ship' && target !== 'replace' || shipId !== '');

    return <StopModal id="voyage-shop-heading" title="Trading Post" onClose={onClose}>
        <div className="text-sm">Doubloons: <span className="font-semibold text-gold">{expedition.currency.toLocaleString()}</span></div>
        <p className="text-sm text-muted">Spend your doubloons on as many wares as you can afford, then sail on.</p>
        <ul className="grid gap-2">
            {node.offer?.choices.map((option) => {
                const { title, detail } = describeChoice(option, state);
                const price = option.price ?? 0;
                return <li key={option.id}>
                    <button type="button" aria-pressed={option.id === itemId} disabled={option.sold || pending}
                        onClick={() => { setItemId(option.id); setShipId(''); }}
                        className={`grid size-full content-start gap-1 rounded-lg border-2 bg-deep p-3 text-left enabled:cursor-pointer disabled:opacity-50 ${insetPanel} ${option.id === itemId && !option.sold ? 'border-gold' : 'border-transparent enabled:hover:border-line'}`}>
                        <span className="flex justify-between gap-2 font-semibold text-gold">
                            <span>{title}</span>
                            <span className={price > expedition.currency && !option.sold ? 'text-muted' : ''}>{option.sold ? 'Sold' : `${price.toLocaleString()} doubloons`}</span>
                        </span>
                        <span className="text-sm text-muted">{detail}</span>
                    </button>
                </li>;
            })}
        </ul>
        {item && <ShipTarget choice={item} target={target} ships={ships} shipId={shipId} onChange={setShipId} />}
        {item && !affordable && <p className="text-sm text-muted" role="status">You can’t afford that yet.</p>}
        <div className="flex flex-wrap justify-end gap-2">
            <Button disabled={pending} onClick={() => { setAction('leave'); onLeave(); }}>
                <SwapLabel current={pending && action === 'leave' ? 'Leaving…' : 'Leave the Trading Post'} labels={['Leave the Trading Post', 'Leaving…']} />
            </Button>
            <Button variant="primary" disabled={!ready || pending} onClick={() => {
                setAction('buy');
                onBuy(answerFor(itemId, target, shipId));
                setItemId(null);
                setShipId('');
            }}><SwapLabel current={pending && action === 'buy' ? 'Buying…' : 'Buy'} labels={['Buy', 'Buying…']} /></Button>
        </div>
    </StopModal>;
}

function ShipTarget({ choice, target, ships, shipId, onChange }: {
    choice: Choice;
    target: Target;
    ships: Expedition['ships'];
    shipId: string;
    onChange: (shipId: string) => void;
}) {
    if (target === 'none') return null;

    return <label className="grid gap-1 text-sm">
        {target === 'replace' ? 'The fleet is full. Ship to replace (its weapon goes to the hold)' : target === 'equip' ? 'Equip on (optional; otherwise it goes to the hold)' : 'Ship'}
        <Select value={shipId} onChange={onChange} placeholder="Choose a ship…"
            options={[
                ...(target === 'equip' ? [{ value: '', label: 'Send to the hold' }] : []),
                ...ships.map((ship) => ({
                    value: String(ship.id),
                    label: ship.name,
                    description: shipDetail(choice, ship.upgrades, ship.weaponEnhancement),
                    disabled: !eligible(choice, ship.upgrades, ship.weaponEnhancement),
                })),
            ]} />
    </label>;
}

type Target = 'none' | 'ship' | 'equip' | 'replace';

const answerFor = (choiceId: string | null, target: Target, shipId: string): OfferAnswer => ({
    choiceId,
    shipId: target === 'ship' || target === 'equip' ? (shipId === '' ? null : Number(shipId)) : null,
    replaceShipId: target === 'replace' ? Number(shipId) : null,
});

function targetOf(choice: Choice | null, fleetFull: boolean): Target {
    if (choice === null) return 'none';
    if (choice.kind === 'enhancement' || choice.kind === 'part-upgrade') return 'ship';
    if (choice.kind === 'weapon') return 'equip';
    if (choice.kind === 'recruit' && fleetFull) return 'replace';
    return 'none';
}

function eligible(choice: Choice, upgrades: Record<PartId, number>, enhancement: number): boolean {
    if (choice.kind === 'part-upgrade') return upgrades[choice.part ?? 'hull'] < 10;
    if (choice.kind === 'enhancement') return enhancement < 10;
    return true;
}

function shipDetail(choice: Choice, upgrades: Record<PartId, number>, enhancement: number): string | undefined {
    if (choice.kind === 'part-upgrade') return `${partLabels[choice.part ?? 'hull']} +${upgrades[choice.part ?? 'hull']}`;
    if (choice.kind === 'enhancement') return `Weapon +${enhancement}`;
    return undefined;
}

export function Harbor({ state, expedition, pending, onUse, onClose }: {
    state: ExpeditionState;
    expedition: Expedition;
    pending: boolean;
    onUse: (shipId: number | null, part: PartId | null) => void;
    onClose: () => void;
}) {
    const ships = afloat(expedition);
    const [shipId, setShipId] = useState(String(ships[0]?.id ?? ''));
    const [service, setService] = useState<'repair' | 'fleet-repair' | PartId>('repair');
    const ship = ships.find((candidate) => String(candidate.id) === shipId);
    const fleetWide = service === 'fleet-repair';

    return <StopModal id="voyage-harbor-heading" title="Repair Harbor" onClose={onClose}>
        <p className="text-sm text-muted">The shipwrights can mend one ship by {state.repairPercent}% of its maximum hull, mend every ship by {state.fleetRepairPercent}%, or fit one ship with a part upgrade.</p>
        <label className="grid gap-1 text-sm">Service
            <Select value={service} onChange={(value) => setService(value as 'repair' | 'fleet-repair' | PartId)} options={[
                { value: 'repair', label: `Repair One Ship ${state.repairPercent}%` },
                { value: 'fleet-repair', label: `Repair the Fleet ${state.fleetRepairPercent}%`, description: 'Every ship afloat' },
                ...partIds.map((part) => ({
                    value: part,
                    label: `${partLabels[part]} Upgrade`,
                    description: ship ? `Currently +${ship.upgrades[part]}` : undefined,
                    disabled: ship !== undefined && ship.upgrades[part] >= 10,
                })),
            ]} />
        </label>
        {!fleetWide && <label className="grid gap-1 text-sm">Ship
            <Select value={shipId} onChange={setShipId} options={ships.map((candidate) => ({
                value: String(candidate.id),
                label: candidate.name,
                description: `Hull ${candidate.hull.toLocaleString()} / ${candidate.maxHull.toLocaleString()}`,
            }))} />
        </label>}
        <div className="flex justify-end gap-2">
            <Button variant="primary" disabled={pending || (!fleetWide && !ship)}
                onClick={() => fleetWide ? onUse(null, null) : ship && onUse(ship.id, service === 'repair' ? null : service)}><SwapLabel current={pending ? 'Working…' : 'Use the Harbor'} labels={['Use the Harbor', 'Working…']} /></Button>
        </div>
    </StopModal>;
}
