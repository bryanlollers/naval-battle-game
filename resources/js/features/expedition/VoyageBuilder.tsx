import { ArrowLeft, ArrowRight, Minus, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Select } from '../../shared/Select';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { Button, SwapLabel, insetPanel } from '../../shared/ui';
import { rarityText } from '../../shared/WeaponName';
import { upgradedStat } from '../../shared/shipData';
import type { ExpeditionState, PartId, UpgradeId } from './expeditionData';
import { partIds, partStatLabels, shipTypeLabel, skillSupported, upgradeIds, upgradeLabels } from './expeditionData';

export interface StartingShip {
    shipType: string;
    weaponDesignId: string;
    upgrades: Record<UpgradeId, number>;
}

interface DraftShip extends StartingShip {
    key: number;
}

const emptyUpgrades = () => Object.fromEntries(upgradeIds.map((id) => [id, 0])) as Record<UpgradeId, number>;

export function VoyageBuilder({ state, pending, onStart }: {
    state: ExpeditionState;
    pending: boolean;
    onStart: (ships: StartingShip[], skillId: string) => void;
}) {
    const rules = state.construction;
    const [ships, setShips] = useState<DraftShip[]>([]);
    const [skillId, setSkillId] = useState('');
    const [nextKey, setNextKey] = useState(1);

    const cost = (type: string) => rules.ships.find((ship) => ship.shipType === type)?.cost ?? 0;
    const shipPoints = ships.reduce((sum, ship) => sum + cost(ship.shipType), 0);
    const upgradePoints = ships.reduce((sum, ship) => sum + upgradeIds.reduce((total, id) => total + ship.upgrades[id], 0), 0);
    const baseCurrency = ships.length >= state.maxShips ? rules.fullFleetCurrency : rules.currency;
    const currency = baseCurrency + Math.max(0, rules.shipPointBudget - shipPoints) * rules.unusedShipPointCurrency;
    const skill = state.skills[skillId];
    const factionSkill = state.factionSkillId ? state.skills[state.factionSkillId] : null;
    const weaponIds = ships.map((ship) => ship.weaponDesignId);
    const skillOk = skill !== undefined && skillSupported(skill.requiredTargeting, weaponIds, state);

    const problems = [
        ships.length < rules.minShips && `Add at least ${rules.minShips} ships.`,
        upgradePoints < rules.upgradePoints && `Allocate ${rules.upgradePoints - upgradePoints} more upgrade ${rules.upgradePoints - upgradePoints === 1 ? 'point' : 'points'}.`,
        !skill && 'Choose a starting skill.',
        skill && !skillOk && `${skill.name} needs a ${skill.requiredTargeting} weapon in the fleet.`,
    ].filter((problem): problem is string => typeof problem === 'string');

    const add = (shipType: string) => {
        setShips((current) => [...current, { key: nextKey, shipType, weaponDesignId: rules.weapons[0], upgrades: emptyUpgrades() }]);
        setNextKey((key) => key + 1);
    };
    const update = (key: number, change: Partial<StartingShip>) =>
        setShips((current) => current.map((ship) => ship.key === key ? { ...ship, ...change } : ship));
    const move = (index: number, offset: number) => setShips((current) => {
        const next = [...current];
        [next[index], next[index + offset]] = [next[index + offset], next[index]];
        return next;
    });

    return <section aria-labelledby="voyage-builder-heading" className="grid gap-4">
        <div>
            <h2 id="voyage-builder-heading" className="font-display text-2xl text-gold">Prepare Your Voyage</h2>
            <p className="text-muted">Spend ship points on {rules.minShips} to {state.maxShips} ships, arm each one and distribute your starting upgrades. Ships sunk on the voyage stay lost, and your harbor fleet is never at risk.</p>
        </div>

        <dl className="grid grid-cols-3 gap-2" aria-live="polite">
            <Budget label="Ship points used" value={`${shipPoints} / ${rules.shipPointBudget}`} />
            <Budget label="Upgrade points used" value={`${upgradePoints} / ${rules.upgradePoints}`} />
            <Budget label="Doubloons" value={currency.toLocaleString()} />
        </dl>
        <p className="text-sm text-muted">Each unused ship point becomes {rules.unusedShipPointCurrency} doubloons when you set sail.</p>

        <div className="flex flex-wrap gap-2" role="group" aria-label="Add a ship">
            {rules.ships.map((option) => <Button key={option.shipType} disabled={pending || ships.length >= state.maxShips || shipPoints + option.cost > rules.shipPointBudget}
                onClick={() => add(option.shipType)}>
                <Plus className="size-4" aria-hidden="true" /> {shipTypeLabel(option.shipType)} ({option.cost})
            </Button>)}
        </div>

        <ul className="grid gap-3 md:grid-cols-3">
            {ships.map((ship, index) => {
                const info = rules.ships.find((option) => option.shipType === ship.shipType);
                const name = `${shipTypeLabel(ship.shipType)} ${index + 1}`;
                return <li key={ship.key} className={`grid content-start gap-2 rounded-xl bg-deep p-3 ${insetPanel}`}>
                    <div className="flex items-start justify-between gap-2">
                        <div>
                            <h3 className="font-display text-lg text-gold">{shipTypeLabel(ship.shipType)}</h3>
                            <div className="min-h-[2lh] text-xs text-muted">{info?.role} · {info?.cost} ship points</div>
                        </div>
                        <div className="flex gap-1">
                            <Button aria-label={`Move ${name} left`} disabled={pending || index === 0} onClick={() => move(index, -1)}>
                                <ArrowLeft className="size-4" aria-hidden="true" /></Button>
                            <Button aria-label={`Move ${name} right`} disabled={pending || index === ships.length - 1} onClick={() => move(index, 1)}>
                                <ArrowRight className="size-4" aria-hidden="true" /></Button>
                            <Button aria-label={`Remove ${name}`} disabled={pending} onClick={() => setShips((current) => current.filter((entry) => entry.key !== ship.key))}>
                                <X className="size-4" aria-hidden="true" /></Button>
                        </div>
                    </div>
                    <div className="flex h-32 items-center justify-center">
                        <ShipPortrait faction={state.faction} type={ship.shipType} className="size-32" />
                    </div>
                    <Select value={ship.weaponDesignId} disabled={pending} aria-label={`${name} weapon`} onChange={(value) => update(ship.key, { weaponDesignId: value })}
                        options={rules.weapons.map((id) => ({
                            value: id,
                            label: state.weapons[id]?.name ?? id,
                            description: state.weapons[id]?.targeting.replace('-', ' '),
                            labelClassName: rarityText[state.weapons[id]?.rarity ?? 'common'],
                        }))} />
                    <ul className="grid gap-1">
                        {upgradeIds.map((upgrade) => {
                            const level = ship.upgrades[upgrade];
                            const label = `${name} ${upgradeLabels[upgrade].toLowerCase()}`;
                            return <li key={upgrade} className="flex items-center justify-between gap-2 text-sm">
                                <span className="grid">
                                    <span>{upgradeLabels[upgrade]} <span className="text-gold">+{level}</span></span>
                                    {upgrade !== 'weapon-enhancement' && info?.stats && <span className="text-xs text-muted">
                                        {partStatLabels[upgrade]} {upgradedStat(info.stats[upgrade as PartId], level, state.partGains[ship.shipType][upgrade as PartId])}
                                    </span>}
                                </span>
                                <span className="flex gap-1">
                                    <Button aria-label={`Lower ${label}`} disabled={pending || level === 0}
                                        onClick={() => update(ship.key, { upgrades: { ...ship.upgrades, [upgrade]: level - 1 } })}>
                                        <Minus className="size-3" aria-hidden="true" /></Button>
                                    <Button aria-label={`Raise ${label}`} disabled={pending || level >= rules.upgradeCap || upgradePoints >= rules.upgradePoints}
                                        onClick={() => update(ship.key, { upgrades: { ...ship.upgrades, [upgrade]: level + 1 } })}>
                                        <Plus className="size-3" aria-hidden="true" /></Button>
                                </span>
                            </li>;
                        })}
                    </ul>
                </li>;
            })}
            {Array.from({ length: Math.max(0, state.maxShips - ships.length) }, (_, index) =>
                <li key={`empty-${index}`} className="flex min-h-32 items-center justify-center rounded-xl border border-dashed border-line/50 p-3 text-sm text-muted">Empty berth</li>)}
        </ul>

        <div className="grid gap-3 sm:grid-cols-2">
            <div className="grid content-start gap-1">
                <span className="text-sm text-muted">Faction skill</span>
                <div className="flex items-center justify-between gap-2 rounded-md border border-line bg-ink px-3 py-2 text-text">
                    <span>{factionSkill?.name ?? 'None'}</span>
                    {factionSkill && <span className="text-sm text-muted">Always equipped</span>}
                </div>
                {factionSkill && <p className="text-sm text-muted">{factionSkill.description}</p>}
            </div>
            <div className="grid content-start gap-1">
                <span className="text-sm text-muted">Starting skill</span>
                <Select autoPlacement value={skillId} disabled={pending} placeholder="Choose a skill…" aria-label="Starting skill" onChange={setSkillId}
                    options={rules.skills.map((id) => ({
                        value: id,
                        label: state.skills[id]?.name ?? id,
                        description: state.skills[id]?.description,
                        disabled: !skillSupported(state.skills[id]?.requiredTargeting ?? null, weaponIds, state),
                    }))} />
                {skill && <p className="text-sm text-muted">{skill.description}</p>}
            </div>
        </div>

        {problems.length > 0 && <ul className="list-disc pl-5 text-sm text-muted" aria-live="polite">
            {problems.map((problem) => <li key={problem}>{problem}</li>)}
        </ul>}
        <div className="flex justify-end gap-2">
            <Button disabled={pending} onClick={() => { setShips([]); setSkillId(''); }}>Reset Fleet</Button>
            <Button variant="primary" disabled={pending || problems.length > 0}
                onClick={() => onStart(ships.map(({ shipType, weaponDesignId, upgrades }) => ({ shipType, weaponDesignId, upgrades })), skillId)}>
                <SwapLabel current={pending ? 'Setting Sail…' : 'Begin Voyage'} labels={['Begin Voyage', 'Setting Sail…']} />
            </Button>
        </div>
    </section>;
}

function Budget({ label, value }: { label: string; value: string }) {
    return <div className={`grid gap-0.5 rounded-lg bg-deep px-3 py-1.5 ${insetPanel}`}>
        <dt className="text-[0.65rem] font-semibold tracking-widest text-muted uppercase">{label}</dt>
        <dd className="font-display text-lg text-gold">{value}</dd>
    </div>;
}
