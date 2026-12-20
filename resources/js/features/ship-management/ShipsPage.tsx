import { rarityText, WeaponName } from '../../shared/WeaponName';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { errorMessage, request } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { DayProgress } from '../../shared/DayProgress';
import { isSalvageShipBuilt, SalvagePortrait, type SalvageShip } from '../../shared/salvage';
import { ConfirmDialog } from '../../shared/ConfirmDialog';
import { Select } from '../../shared/Select';
import { weaponLabel, type Weapon } from '../../shared/weaponData';
import { isBuilt, parts, stats } from '../../shared/shipData';
import type { SalvageShipDesign, Ship } from '../../shared/shipData';
import { masteryFor, type Mastery } from '../../shared/masteryData';
import { Button, Details, ErrorText, Field, insetPanel, Panel, SwapLabel, woodTexture } from '../../shared/ui';
import { Tooltip } from '../../shared/Tooltip';

interface ShipsPageProps {
    ships: Ship[];
    locked: ReadonlyMap<number, string>;
    currentDay: number;
    salvageShips: SalvageShip[];
    salvageDesigns: SalvageShipDesign[];
    mastery: Mastery;
    onRename: (id: number, name: string) => void;
    weapons: Weapon[];
    onEquip: (shipId: number, weaponId: number) => Promise<void>;
    /** Open this ship's part upgrades in the Shipyard. */
    onUpgrade: (id: number) => void;
    onSell: (id: number) => Promise<void>;
    onSellSalvage: (id: number) => Promise<void>;
}

export const underConstruction = 'Under construction';

const listButton = 'flex h-full w-full cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-left hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10';

function salvageStatus(ship: SalvageShip, currentDay: number) {
    if (!isSalvageShipBuilt(ship, currentDay)) return underConstruction;
    return ship.dispatch ? `At ${ship.dispatch.regionName}` : 'In port';
}

export function ShipsPage({ ships, locked, currentDay, salvageShips, salvageDesigns, mastery, weapons, onRename, onEquip, onUpgrade, onSell, onSellSalvage }: ShipsPageProps) {
    const [selectedKey, setSelectedKey] = useState<string | null>(null);
    const selectedSalvage = salvageShips.find((ship) => `salvage:${ship.id}` === selectedKey);
    const selected = selectedSalvage ? undefined : ships.find((ship) => `combat:${ship.id}` === selectedKey) ?? ships[0];
    const shownSalvage = selectedSalvage ?? (selected ? undefined : salvageShips[0]);

    return <Panel>
        {selected || shownSalvage ? <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <div className="grid content-start gap-4 self-start">
            <section className="grid gap-2" aria-labelledby="ships-combat-heading">
            <h2 id="ships-combat-heading" className={sectionHeading}>Combat Ships</h2>
            {ships.length === 0 && <p className="text-sm text-muted">No combat ships.</p>}
            <ul className="grid auto-rows-fr content-start gap-2" aria-label="Combat ships">
                {ships.map((ship) => <li key={ship.id}>
                    <button type="button" aria-pressed={selected?.id === ship.id} onClick={() => setSelectedKey(`combat:${ship.id}`)}
                        className={listButton}>
                        <ShipPortrait faction={ship.faction} type={ship.type}
                            className={`w-12 shrink-0 ${locked.get(ship.id) === underConstruction ? 'opacity-40 grayscale' : ''}`} />
                        <span className="grid min-w-0 gap-0.5">
                            <Tooltip label={ship.name} overflowOnly className="flex min-w-0"><strong className="truncate">{ship.name}</strong></Tooltip>
                            <span className="text-xs capitalize text-muted">{ship.type}</span>
                            {locked.has(ship.id) && <span className="text-xs font-semibold text-gold">{locked.get(ship.id)}</span>}
                        </span>
                    </button>
                </li>)}
            </ul>
            </section>
            {salvageShips.length > 0 && <section className="grid gap-2" aria-labelledby="ships-salvage-heading">
                <h2 id="ships-salvage-heading" className={sectionHeading}>Salvage Ships</h2>
                <ul className="grid auto-rows-fr content-start gap-2" aria-label="Salvage ships">
                    {salvageShips.map((ship) => <li key={ship.id}>
                        <button type="button" aria-pressed={shownSalvage?.id === ship.id} onClick={() => setSelectedKey(`salvage:${ship.id}`)} className={listButton}>
                            <SalvagePortrait size={ship.size} className={`w-12 shrink-0 ${isSalvageShipBuilt(ship, currentDay) ? '' : 'opacity-40 grayscale'}`} />
                            <span className="grid min-w-0 gap-0.5">
                                <strong className="truncate">{ship.name}</strong>
                                <span className="text-xs text-muted">Salvage vessel</span>
                                <span className="text-xs font-semibold text-gold">{salvageStatus(ship, currentDay)}</span>
                            </span>
                        </button>
                    </li>)}
                </ul>
            </section>}
            </div>
            <div className={`grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
                {shownSalvage
                    ? <SalvageShipDetails key={shownSalvage.id} ship={shownSalvage} design={salvageDesigns.find((design) => design.type === shownSalvage.size)} currentDay={currentDay}
                        onSell={() => onSellSalvage(shownSalvage.id)} />
                    : selected && <ShipDetails key={selected.id} ship={selected} ships={ships} lockedShips={locked} locked={locked.get(selected.id)} currentDay={currentDay} mastery={mastery} onRename={(name) => onRename(selected.id, name)}
                    weapons={weapons} onEquip={(weaponId) => onEquip(selected.id, weaponId)}
                    onUpgrade={() => onUpgrade(selected.id)} onSell={() => onSell(selected.id)} />}
            </div>
        </div> : <p className="text-muted">No owned ships.</p>}
    </Panel>;
}

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';

function SellShip({ name, price, disabledReason, onSell, children }: { name: string; price: number; disabledReason: string | null; onSell: () => Promise<void>; children: ReactNode }) {
    const [confirming, setConfirming] = useState(false);

    async function sell() {
        await onSell();
        showNotice(`${name} sold for ${price.toLocaleString()} gold.`);
    }

    return <>
        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4">
            <span className="text-sm text-muted">Sell value: <span className="font-semibold text-gold">{price.toLocaleString()} gold</span></span>
            <Button variant="confirm" disabled={disabledReason !== null} onClick={() => setConfirming(true)}>Sell Ship</Button>
        </div>
        {disabledReason && <p className="text-xs text-muted">{disabledReason}</p>}
        {confirming && <ConfirmDialog title={`Sell ${name}?`} confirmLabel="Sell Ship" pendingLabel="Selling…" destructive
            onConfirm={sell} onClose={() => setConfirming(false)}>
            <p>Sell <strong className="text-text">{name}</strong> for <strong className="text-gold">{price.toLocaleString()} gold</strong>? {children} This cannot be undone.</p>
        </ConfirmDialog>}
    </>;
}

function SalvageShipDetails({ ship, design, currentDay, onSell }: { ship: SalvageShip; design: SalvageShipDesign | undefined; currentDay: number; onSell: () => Promise<void> }) {
    return <>
        <div className="grid justify-items-center gap-3 text-center">
            <div className="grid h-40 w-full place-items-center">
                <SalvagePortrait size={ship.size} className="h-full max-w-full" />
            </div>
            <div className="min-w-0">
                <p className="font-display text-sm text-muted">Salvage vessel</p>
                <h3 className="text-xl font-bold">{ship.name}</h3>
                {design && <p className="mt-1 text-sm text-text/80">{design.description}</p>}
            </div>
        </div>
        {!isSalvageShipBuilt(ship, currentDay)
            ? <DayProgress label={`${ship.name} · Under construction`} completesOnDay={ship.completesOnDay} currentDay={currentDay} />
            : ship.dispatch
                ? <DayProgress label={`Salvage at ${ship.dispatch.regionName}`} detail={`${ship.dispatch.gold.toLocaleString()} gold`}
                    completesOnDay={ship.dispatch.completesOnDay} currentDay={currentDay} />
                : <p className="text-sm text-muted" role="status">In port and ready to salvage. Send it out from Exploration.</p>}
        <h4 className={sectionHeading}>Details</h4>
        <Details columns items={[
            ['Reward multiplier', design ? `${design.goldMultiplier}×` : '—'],
            ['Status', salvageStatus(ship, currentDay)],
        ]} />
        <p className="text-xs text-muted">Salvage ships sail alone on salvage missions. They carry no weapons and cannot join fleets or be upgraded.</p>
        <SellShip name={ship.name} price={ship.sellPrice} onSell={onSell}
            disabledReason={ship.dispatch ? 'Salvage ships cannot be sold while on a salvage mission.' : null}>
            Ships sell for 25% of their build cost.
        </SellShip>
    </>;
}

interface ShipDetailsProps {
    ship: Ship;
    ships: Ship[];
    lockedShips: ReadonlyMap<number, string>;
    /** Why the ship cannot be upgraded right now, if it is at sea. */
    locked: string | undefined;
    currentDay: number;
    mastery: Mastery;
    onRename: (name: string) => void;
    weapons: Weapon[];
    onEquip: (weaponId: number) => Promise<void>;
    onUpgrade: () => void;
    onSell: () => Promise<void>;
}

function ShipDetails({ ship, ships, lockedShips, locked, currentDay, mastery, weapons, onRename, onEquip, onUpgrade, onSell }: ShipDetailsProps) {
    const [name, setName] = useState(ship.name);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const [equipping, setEquipping] = useState(false);
    const [equipError, setEquipError] = useState('');
    const equipped = weapons.find((weapon) => weapon.shipId === ship.id);
    const [swap, setSwap] = useState<{ weapon: Weapon; holder: Ship } | null>(null);
    const holderOf = (weapon: Weapon) => ships.find((entry) => entry.id === weapon.shipId);
    const choices = [...weapons].sort((a, b) => Number(a.shipId !== ship.id) - Number(b.shipId !== ship.id)
        || Number(a.shipId !== null) - Number(b.shipId !== null));

    function describe(weapon: Weapon) {
        if (weapon.shipId === ship.id) return `Equipped · ${weapon.rarity}`;
        const holder = holderOf(weapon);
        if (!holder) return `In inventory · ${weapon.rarity}`;
        const lock = lockedShips.get(holder.id);
        return `On ${holder.name}${lock ? ` · ${lock.toLowerCase()}` : ''} · ${weapon.rarity}`;
    }

    function choose(value: string) {
        const weapon = choices.find((entry) => entry.id === Number(value));
        if (!weapon || weapon.id === equipped?.id) return;
        const holder = holderOf(weapon);
        if (holder) setSwap({ weapon, holder });
        else void equip(weapon);
    }

    async function equip(weapon: Weapon) {
        setEquipping(true);
        setEquipError('');

        try {
            await onEquip(weapon.id);
            showNotice(`${weapon.name} equipped.`);
        } catch (failure) {
            setEquipError(errorMessage(failure));
        } finally {
            setEquipping(false);
        }
    }

    async function confirmSwap(weapon: Weapon, holder: Ship) {
        await onEquip(weapon.id);
        setSwap(null);
        showNotice(`${ship.name} and ${holder.name} swapped weapons.`);
    }

    async function rename(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setPending(true);
        setError('');

        try {
            const result = await request<{ name: string }>('/api/ships/' + ship.id, { method: 'PATCH', data: { name } });
            onRename(result.name);
            setName(result.name);
            showNotice('Ship renamed.');
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <>
        <div className="grid justify-items-center gap-3 text-center">
            <div className="grid h-40 w-full place-items-center">
                <ShipPortrait faction={ship.faction} type={ship.type} className="h-full max-w-full" />
            </div>
            <div className="min-w-0">
                <p className="font-display text-sm capitalize text-muted">{ship.type}</p>
                <h3 className="text-xl font-bold wrap-anywhere">{ship.name}</h3>
            </div>
        </div>
        {!isBuilt(ship, currentDay) && <div className="grid gap-1">
            <DayProgress label={`${ship.name} · Under construction`} completesOnDay={ship.completesOnDay} currentDay={currentDay} />
            <p className="text-xs text-muted">Under construction: its parts and weapon cannot be changed until it is finished.</p>
        </div>}
        <form className="flex flex-wrap items-end gap-2" onSubmit={rename}>
            <div className="min-w-48 flex-1">
                <Field label="Ship name" value={name} maxLength={40} required disabled={pending}
                    onChange={(event) => { setName(event.target.value); }} />
            </div>
            <Button type="submit" disabled={pending || !name.trim() || name.trim() === ship.name}>
                <SwapLabel current={pending ? 'Saving…' : 'Rename Ship'} labels={['Rename Ship', 'Saving…']} />
            </Button>
        </form>
        {error && <ErrorText>{error}</ErrorText>}
        <h4 className={sectionHeading}>Equipped Weapon</h4>
        {locked === undefined && equipped ? <Select aria-label="Equipped weapon" value={String(equipped.id)} disabled={equipping} onChange={choose}
            options={choices.map((weapon) => ({
                value: String(weapon.id),
                label: weaponLabel(weapon.name, weapon.enhancement),
                description: describe(weapon),
                disabled: weapon.shipId !== null && weapon.shipId !== ship.id && lockedShips.has(weapon.shipId),
                labelClassName: `font-bold ${rarityText[weapon.rarity]}`,
            }))} />
            : <p className="flex flex-wrap items-baseline justify-between gap-2 rounded-md border border-line bg-deep px-3 py-2">
                <WeaponName name={ship.weapon.name} rarity={ship.weapon.rarity} enhancement={ship.weapon.enhancement} className="font-bold" />
                <span className="text-sm capitalize text-muted">{ship.weapon.rarity}</span></p>}
        {equipError && <ErrorText>{equipError}</ErrorText>}
        {swap && equipped && <ConfirmDialog title="Swap Weapons?" confirmLabel="Swap Weapons" pendingLabel="Swapping…"
            onConfirm={() => confirmSwap(swap.weapon, swap.holder)} onClose={() => setSwap(null)}>
            <p><strong className="text-text">{weaponLabel(swap.weapon.name, swap.weapon.enhancement)}</strong> is equipped on another ship. This ship takes it,
                and the other ship gets <strong className="text-text">{weaponLabel(equipped.name, equipped.enhancement)}</strong>.</p>
        </ConfirmDialog>}
        <h4 className={sectionHeading}>Ship Stats</h4>
        <Details columns items={stats.map(([key, label, unit]) => {
            const bonus = masteryFor(mastery, ship.type).bonuses[key];
            const applied = Math.max(0, Math.min(bonus, ship.stats[key] - ship.upgradedStats[key]));
            return [label, <>
                {ship.stats[key] - applied}{unit}
                {applied > 0 && <span className="text-success"> +{applied}{unit}</span>}
            </>];
        })} />
        <div className="flex flex-wrap items-center justify-between gap-2">
            <h4 className={sectionHeading}>Part Upgrades</h4>
            <Button disabled={locked !== undefined} onClick={onUpgrade}>Upgrade in Shipyard</Button>
        </div>
        <Details columns items={parts.map(([key, label]) => [label, '+' + ship.upgrades[key]])} />
        <SellShip name={ship.name} price={ship.sellPrice} onSell={onSell}
            disabledReason={lockedShips.get(ship.id) === 'In battle' ? 'Ships cannot be sold during their battle.'
                : !ships.some((other) => other.id !== ship.id && isBuilt(other, currentDay)) ? 'You must keep at least one completed combat ship.' : null}>
            Ships sell for 25% of their build cost and part upgrades. Its weapon returns to your inventory.
        </SellShip>
    </>;
}

