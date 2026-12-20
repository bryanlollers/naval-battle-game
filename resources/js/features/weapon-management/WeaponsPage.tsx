import { WeaponName } from '../../shared/WeaponName';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { errorMessage } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import { ConfirmDialog } from '../../shared/ConfirmDialog';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { Select } from '../../shared/Select';
import { Button, Details, ErrorText, insetPanel, Panel, SwapLabel, woodTexture } from '../../shared/ui';
import { WeaponGrid } from '../../shared/WeaponGrid';
import { WeaponIcon } from '../../shared/WeaponIcon';
import { targetingLabel, weaponLabel } from '../../shared/weaponData';
import type { Weapon } from '../../shared/weaponData';
import { Tooltip } from '../../shared/Tooltip';

interface WeaponShip {
    id: number;
    name: string;
    faction: string;
    type: string;
}

interface Props {
    ships: WeaponShip[];
    weapons: Weapon[];
    inventoryCapacity: number;
    stash: Weapon[];
    stashCapacity: number;
    /** Ships at sea (in battle or away on salvage), by id, with the reason: their weapons cannot change. */
    locked: ReadonlyMap<number, string>;
    building: ReadonlySet<number>;
    onEquip: (shipId: number, weaponId: number) => Promise<void>;
    onStash: (weaponId: number) => Promise<void>;
    onUnstash: (weaponId: number) => Promise<void>;
    onSell: (weaponId: number) => Promise<void>;
    /** Open this weapon's enhancement in the Foundry. */
    onUpgrade: (weaponId: number) => void;
}

const tabs = [['inventory', 'Inventory'], ['stash', 'Stash']] as const;
type Tab = (typeof tabs)[number][0];

export function WeaponsPage({ stash, stashCapacity, onUnstash, onSell, ...props }: Props) {
    const [tab, setTab] = useState<Tab>('inventory');
    const stashFull = stash.length >= stashCapacity;
    const inventoryFull = props.weapons.length >= props.inventoryCapacity;

    return <Panel>
        <div role="tablist" aria-label="Weapon sections" className="mb-5 flex gap-2 border-b border-line pb-3">
            {tabs.map(([id, label]) => <Button key={id} role="tab" id={`weapons-tab-${id}`} aria-selected={tab === id}
                aria-controls={`weapons-panel-${id}`} className="aria-selected:border-gold aria-selected:bg-gold/15" onClick={() => setTab(id)}>{label}</Button>)}
        </div>
        <div role="tabpanel" id={`weapons-panel-${tab}`} aria-labelledby={`weapons-tab-${tab}`}>
            {tab === 'inventory'
                ? <InventoryTab {...props} stashFull={stashFull} />
                : <StashTab stash={stash} capacity={stashCapacity} inventoryFull={inventoryFull} onUnstash={onUnstash} onSell={onSell} />}
        </div>
    </Panel>;
}

type InventoryProps = Omit<Props, 'stash' | 'stashCapacity' | 'onUnstash' | 'onSell'> & { stashFull: boolean };

function InventoryTab({ ships, weapons, inventoryCapacity, locked, building, onEquip, onStash, onUpgrade, stashFull }: InventoryProps) {
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const selected = weapons.find((weapon) => weapon.id === selectedId) ?? weapons[0];

    return <div className="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <WeaponGrid id="inventory" title="Inventory" weapons={weapons} capacity={inventoryCapacity} selectedId={selected?.id} onSelect={setSelectedId}
            holderName={(weapon) => ships.find((ship) => ship.id === weapon.shipId)?.name}
            isMuted={(weapon) => weapon.shipId !== null && building.has(weapon.shipId)} />
        <div className={`grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
            {selected ? <WeaponDetails key={selected.id} weapon={selected} ships={ships} locked={locked} onEquip={onEquip}
                onStash={() => onStash(selected.id)} stashFull={stashFull} onUpgrade={() => onUpgrade(selected.id)} />
                : <p className="text-sm text-muted">The inventory is empty. Buy weapons in the Foundry.</p>}
        </div>
    </div>;
}

interface StashTabProps {
    stash: Weapon[];
    capacity: number;
    inventoryFull: boolean;
    onUnstash: Props['onUnstash'];
    onSell: Props['onSell'];
}

function StashTab({ stash, capacity, inventoryFull, onUnstash, onSell }: StashTabProps) {
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const selected = stash.find((weapon) => weapon.id === selectedId) ?? stash[0];

    return <div className="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <WeaponGrid id="stash" title="Stash" weapons={stash} capacity={capacity} selectedId={selected?.id} onSelect={setSelectedId} />
        <div className={`grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
            {selected ? <StashDetails key={selected.id} weapon={selected} inventoryFull={inventoryFull}
                onUnstash={() => onUnstash(selected.id)} onSell={() => onSell(selected.id)} />
                : <p className="text-sm text-muted">The stash is empty. Move unequipped weapons here from the inventory.</p>}
        </div>
    </div>;
}

function StashDetails({ weapon, inventoryFull, onUnstash, onSell }: { weapon: Weapon; inventoryFull: boolean; onUnstash: () => Promise<void>; onSell: () => Promise<void> }) {
    const [returning, setReturning] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const [error, setError] = useState('');
    const price = weapon.sellPrice.toLocaleString();

    async function sell() {
        await onSell();
        showNotice(`${weaponLabel(weapon.name, weapon.enhancement)} sold for ${price} gold.`);
    }

    async function unstash() {
        setReturning(true);
        setError('');

        try {
            await onUnstash();
            showNotice(`${weaponLabel(weapon.name, weapon.enhancement)} returned to the inventory.`);
        } catch (failure) {
            setError(errorMessage(failure));
            setReturning(false);
        }
    }

    return <>
        <WeaponSummary weapon={weapon} />
        <div className="text-sm">Sell value: <span className="font-semibold text-gold">{price} gold</span></div>
        {error && <ErrorText>{error}</ErrorText>}
        {inventoryFull && <p className="text-sm text-gold" role="status">The inventory is full.</p>}
        <div className="grid grid-cols-1 gap-2">
            <Button disabled={returning || inventoryFull} onClick={() => void unstash()}>
                {returning ? 'Returning to Inventory…' : 'Return to Inventory'}
            </Button>
            <Button variant="confirm" disabled={returning} onClick={() => setConfirming(true)}>Sell Weapon</Button>
        </div>
        {confirming && <ConfirmDialog title={`Sell ${weaponLabel(weapon.name, weapon.enhancement)}?`} confirmLabel="Sell Weapon" pendingLabel="Selling…" destructive
            onConfirm={sell} onClose={() => setConfirming(false)}>
            <p>Sell <strong className="text-text">{weaponLabel(weapon.name, weapon.enhancement)}</strong> for <strong className="text-gold">{price} gold</strong>? This cannot be undone.</p>
        </ConfirmDialog>}
    </>;
}

function WeaponSummary({ weapon }: { weapon: Weapon }) {
    return <>
        <div className="grid justify-items-center gap-3 text-center">
            <WeaponIcon icon={weapon.icon} rarity={weapon.rarity} className="h-32 w-40" />
            <div className="min-w-0">
                <p className="font-display text-sm capitalize text-muted">{weapon.rarity}</p>
                <h3 className="text-xl font-bold wrap-anywhere"><WeaponName name={weapon.name} rarity={weapon.rarity} enhancement={weapon.enhancement} /></h3>
            </div>
        </div>
        <h4 className={sectionHeading}>Weapon Stats</h4>
        <Details items={[
            ['Base damage', weapon.baseDamage],
            ['Accuracy', `${weapon.accuracy}%`],
            ['Targeting', targetingLabel(weapon)],
        ]} />
    </>;
}

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';

interface WeaponDetailsProps {
    weapon: Weapon;
    ships: WeaponShip[];
    locked: ReadonlyMap<number, string>;
    onEquip: Props['onEquip'];
    onStash: () => Promise<void>;
    stashFull: boolean;
    onUpgrade: () => void;
}

function WeaponDetails({ weapon, ships, locked, onEquip, onStash, stashFull, onUpgrade }: WeaponDetailsProps) {
    const [target, setTarget] = useState('');
    const [pendingAction, setPendingAction] = useState<'equip' | 'stash' | null>(null);
    const pending = pendingAction !== null;
    const [error, setError] = useState('');
    const holder = ships.find((ship) => ship.id === weapon.shipId);
    const holderLock = weapon.shipId === null ? undefined : locked.get(weapon.shipId);
    const candidates = ships.filter((ship) => ship.id !== weapon.shipId && !locked.has(ship.id));

    async function run(kind: 'equip' | 'stash', action: () => Promise<void>, notice: string) {
        setPendingAction(kind);
        setError('');

        try {
            await action();
            showNotice(notice);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPendingAction(null);
        }
    }

    function equip(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const ship = candidates.find((entry) => entry.id === Number(target));
        if (!ship) return;
        void run('equip', async () => { await onEquip(ship.id, weapon.id); setTarget(''); }, `${weaponLabel(weapon.name, weapon.enhancement)} equipped on ${ship.name}.`);
    }

    return <>
        <WeaponSummary weapon={weapon} />
        <h4 className={sectionHeading}>Equipped On</h4>
        {holder ? <div className="flex items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-sm">
            <ShipPortrait faction={holder.faction} type={holder.type} className="w-10 shrink-0" />
            <span className="grid min-w-0 gap-0.5">
                <Tooltip label={holder.name} overflowOnly className="flex min-w-0"><strong className="truncate">{holder.name}</strong></Tooltip>
                {holderLock && <span className="text-xs font-semibold text-gold">{holderLock}</span>}
            </span>
        </div> : <p className="text-sm text-muted">Not equipped</p>}
        {!holderLock && candidates.length > 0 && <form className="grid grid-cols-1 gap-2" onSubmit={equip}>
            <label className="grid min-w-0 gap-1 text-sm font-medium">Equip on
                <Select value={target} disabled={pending} placeholder="Choose a ship" onChange={(value) => { setTarget(value); }}
                    options={candidates.map((ship) => ({ value: String(ship.id), label: ship.name }))} />
            </label>
            <Button type="submit" variant="primary" disabled={pending || !target}><SwapLabel current={pendingAction === 'equip' ? 'Equipping…' : 'Equip'} labels={['Equip', 'Equipping…']} /></Button>
        </form>}
        {error && <ErrorText>{error}</ErrorText>}
        <div className="grid grid-cols-1 gap-2">
            {!holder && <Tooltip className="grid" label={stashFull ? 'The stash is full' : undefined}><Button disabled={pending || stashFull}
                onClick={() => void run('stash', onStash, `${weaponLabel(weapon.name, weapon.enhancement)} moved to the stash.`)}>{pendingAction === 'stash' ? 'Moving to Stash\u2026' : 'Move to Stash'}</Button></Tooltip>}
            <Button disabled={pending || holderLock !== undefined} onClick={onUpgrade}>Upgrade in Foundry</Button>
        </div>
    </>;
}
