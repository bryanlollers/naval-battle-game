import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { Select } from '../../shared/Select';
import { SkillIcon } from '../../shared/SkillIcon';
import { Button, ProgressBar, insetPanel } from '../../shared/ui';
import { WeaponName } from '../../shared/WeaponName';
import { rarityText } from '../../shared/WeaponName';
import type { Expedition, ExpeditionShip, ExpeditionState } from './expeditionData';
import { afloat, partIds, partLabels, shipTypeLabel } from './expeditionData';

interface FleetProps {
    state: ExpeditionState;
    expedition: Expedition;
    locked: boolean;
    pending: boolean;
    onLoadout: (formation: number[], skillIds: string[]) => void;
    onSwap: (shipId: number, weaponId: number) => void;
    onDiscard: (weaponId: number) => void;
}

export function ExpeditionFleet({ state, expedition, locked, pending, onLoadout, onSwap, onDiscard }: FleetProps) {
    const ships = afloat(expedition);
    const lost = expedition.ships.filter((ship) => ship.sunk);
    const formation = ships.map((ship) => ship.id);
    const disabled = locked || pending;

    const move = (index: number, offset: number) => {
        const next = [...formation];
        [next[index], next[index + offset]] = [next[index + offset], next[index]];
        onLoadout(next, expedition.equippedSkills);
    };

    return <div className="grid content-start gap-6">
        <section aria-labelledby="voyage-fleet-heading" className="grid content-start gap-2">
            <h2 id="voyage-fleet-heading" className="font-display text-xl text-gold">Fleet ({ships.length}/{state.maxShips})</h2>
            <ul className="grid gap-3">
                {ships.map((ship, index) => <li key={ship.id} className={`grid gap-2 rounded-lg bg-deep p-3 ${insetPanel}`}>
                    <ShipRow ship={ship} expedition={expedition} state={state} />
                    <div className="flex flex-wrap items-center gap-2">
                        <Button aria-label={`Move ${ship.name} forward`} disabled={disabled || index === 0} onClick={() => move(index, -1)}>
                            <ArrowUp className="size-4" aria-hidden="true" /></Button>
                        <Button aria-label={`Move ${ship.name} back`} disabled={disabled || index === ships.length - 1} onClick={() => move(index, 1)}>
                            <ArrowDown className="size-4" aria-hidden="true" /></Button>
                        {expedition.weapons.length > 0 && <Select value="" disabled={disabled} className="min-w-48" aria-label={`Swap ${ship.name}'s weapon`}
                            placeholder="Swap weapon…" onChange={(value) => onSwap(ship.id, Number(value))}
                            options={expedition.weapons.map((weapon) => ({
                                value: String(weapon.id),
                                label: `${state.weapons[weapon.designId]?.name ?? weapon.designId}${weapon.enhancement > 0 ? ` +${weapon.enhancement}` : ''}`,
                                labelClassName: rarityText[state.weapons[weapon.designId]?.rarity ?? 'common'],
                            }))} />}
                    </div>
                </li>)}
            </ul>
            {lost.length > 0 && <p className="text-sm text-muted">Lost at sea: {lost.map((ship) => ship.name).join(', ')}.</p>}
        </section>
        <section aria-labelledby="voyage-hold-heading" className="grid content-start gap-2">
                <h2 id="voyage-hold-heading" className="font-display text-xl text-gold">Hold ({expedition.weapons.length}/{state.inventoryLimit})</h2>
                <ul className="grid auto-rows-[minmax(2.75rem,auto)] gap-1">
                    {expedition.weapons.map((weapon) => {
                        const info = state.weapons[weapon.designId];
                        return <li key={weapon.id} className="flex items-center justify-between gap-2 rounded-lg bg-deep px-3">
                            <span>{info ? <WeaponName name={info.name} rarity={info.rarity} enhancement={weapon.enhancement} /> : weapon.designId}
                                <span className="text-sm text-muted"> · {info?.type}</span></span>
                            <Button aria-label={`Discard ${info?.name ?? 'weapon'}`} disabled={pending} onClick={() => onDiscard(weapon.id)}>
                                <Trash2 className="size-4" aria-hidden="true" /></Button>
                        </li>;
                    })}
                    {Array.from({ length: Math.max(0, state.inventoryLimit - expedition.weapons.length) }, (_, index) =>
                        <li key={`empty-${index}`} className="flex items-center rounded-lg border border-dashed border-line/50 px-3 text-sm text-muted">Empty slot</li>)}
                </ul>
        </section>
    </div>;
}

function ShipRow({ ship, expedition, state }: { ship: ExpeditionShip; expedition: Expedition; state: ExpeditionState }) {
    const weapon = state.weapons[ship.weaponDesignId];
    const upgrades = partIds.filter((part) => ship.upgrades[part] > 0);

    return <div className="flex items-center gap-3">
        <ShipPortrait faction={expedition.faction} type={ship.shipType} className="w-20 shrink-0" />
        <div className="grid min-w-0 flex-1 gap-1">
            <p className="font-semibold">{ship.name} <span className="text-sm text-muted">· {shipTypeLabel(ship.shipType)}</span></p>
            <ProgressBar value={ship.hull} max={ship.maxHull} label={`${ship.name} hull`} />
            <p className="text-sm text-muted">Hull {ship.hull.toLocaleString()} / {ship.maxHull.toLocaleString()}</p>
            <p className="text-sm">{weapon ? <WeaponName name={weapon.name} rarity={weapon.rarity} enhancement={ship.weaponEnhancement} /> : ship.weaponDesignId}</p>
            {upgrades.length > 0 && <p className="text-xs text-muted">{upgrades.map((part) => `${partLabels[part]} +${ship.upgrades[part]}`).join(' · ')}</p>}
        </div>
    </div>;
}

export function SkillPicker({ state, expedition, disabled, onSave }: { state: ExpeditionState; expedition: Expedition; disabled: boolean; onSave: (skillIds: string[]) => void }) {
    const selected = expedition.equippedSkills;
    const factionId = state.factionSkillId;
    const faction = factionId ? state.skills[factionId] : null;

    return <section aria-labelledby="voyage-skills-heading" className="grid content-start gap-2">
        <h2 id="voyage-skills-heading" className="font-display text-xl text-gold">Skills ({selected.length}/3)</h2>
        <ul className="grid auto-rows-fr gap-2 sm:grid-cols-2">
            {factionId && faction && <li className="grid">
                <div className={`flex size-full items-center gap-3 rounded-lg bg-deep p-2 ring-1 ring-gold ${insetPanel}`}>
                    <SkillIcon skillId={factionId} className="size-12 shrink-0" />
                    <span className="min-w-0 flex-1"><span className="font-semibold text-gold">{faction.name}</span>
                        <span className="block text-sm text-muted">{faction.description}</span></span>
                    <span className="text-xs font-semibold text-success">Faction skill, always ready</span>
                </div>
            </li>}
            {expedition.learnedSkills.map((id) => {
                const on = selected.includes(id);
                return <li key={id} className="grid">
                    <button type="button" aria-pressed={on} disabled={disabled || (!on && selected.length >= 3)}
                        onClick={() => onSave(on ? selected.filter((skill) => skill !== id) : [...selected, id])}
                        className={`flex size-full items-center gap-3 rounded-lg bg-deep p-2 text-left ring-1 transition enabled:cursor-pointer enabled:hover:ring-gold/70 disabled:opacity-50 ${on ? 'ring-gold' : 'ring-line'} ${insetPanel}`}>
                        <SkillIcon skillId={id} className={`size-12 shrink-0 ${on ? '' : 'grayscale'}`} />
                        <span className="min-w-0 flex-1"><span className={`font-semibold ${on ? 'text-gold' : ''}`}>{state.skills[id]?.name ?? id}</span>
                            <span className="block text-sm text-muted">{state.skills[id]?.description}</span></span>
                        <span className={`text-xs font-semibold ${on ? 'text-success' : 'text-muted'}`}>{on ? 'Equipped' : 'Stowed'}</span>
                    </button>
                </li>;
            })}
        </ul>
    </section>;
}
