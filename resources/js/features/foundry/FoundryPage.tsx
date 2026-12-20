import { useState } from 'react';
import { errorMessage } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import type { Ship } from '../../shared/shipData';
import { Button, Details, ErrorText, insetPanel, Panel, SwapLabel, woodTexture } from '../../shared/ui';
import { WeaponGrid } from '../../shared/WeaponGrid';
import { WeaponIcon } from '../../shared/WeaponIcon';
import { rarities, targetingLabel } from '../../shared/weaponData';
import { WeaponName, rarityText } from '../../shared/WeaponName';
import { Select } from '../../shared/Select';
import type { Foundry, FoundryDesign, Weapon } from '../../shared/weaponData';
import { Tooltip } from '../../shared/Tooltip';

interface FoundryPageProps {
    foundry: Foundry;
    weapons: Weapon[];
    /** Ships that have finished construction; weapons on other ships cannot be upgraded here. */
    ships: Ship[];
    /** Ships at sea (in battle or away on salvage), by id, with the reason: their weapons cannot be upgraded. */
    locked: ReadonlyMap<number, string>;
    gold: number;
    inventoryFull: boolean;
    inventoryCapacity: number;
    onBuy: (designId: string) => Promise<void>;
    onEnhance: (weaponId: number) => Promise<void>;
    /** Open on the Upgrade tab with this weapon selected, e.g. when sent from Weapons Management. */
    initialUpgradeWeaponId?: number | null;
}

const tabs = [['buy', 'Buy Weapons'], ['upgrade', 'Upgrade Weapons']] as const;
type Tab = (typeof tabs)[number][0];

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';

export function FoundryPage({ foundry, weapons, ships, locked, gold, inventoryFull, inventoryCapacity, onBuy, onEnhance, initialUpgradeWeaponId = null }: FoundryPageProps) {
    const [tab, setTab] = useState<Tab>(initialUpgradeWeaponId === null ? 'buy' : 'upgrade');

    return <Panel>
        <div role="tablist" aria-label="Foundry sections" className="mb-5 flex gap-2 border-b border-line pb-3">
            {tabs.map(([id, label]) => <Button key={id} role="tab" id={`foundry-tab-${id}`} aria-selected={tab === id}
                aria-controls={`foundry-panel-${id}`} className="aria-selected:border-gold aria-selected:bg-gold/15" onClick={() => setTab(id)}>{label}</Button>)}
        </div>
        <div role="tabpanel" id={`foundry-panel-${tab}`} aria-labelledby={`foundry-tab-${tab}`}>
            {tab === 'buy'
                ? <BuyTab foundry={foundry} gold={gold} inventoryFull={inventoryFull} onBuy={onBuy} />
                : <UpgradeTab foundry={foundry} weapons={weapons} capacity={inventoryCapacity} ships={ships} locked={locked} gold={gold} onEnhance={onEnhance} initialWeaponId={initialUpgradeWeaponId} />}
        </div>
    </Panel>;
}

const allFilter = 'all';

function BuyTab({ foundry, gold, inventoryFull, onBuy }: { foundry: Foundry; gold: number; inventoryFull: boolean; onBuy: (designId: string) => Promise<void> }) {
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [typeFilter, setTypeFilter] = useState(allFilter);
    const [rarityFilter, setRarityFilter] = useState(allFilter);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    // The server sends only unlocked designs. Filters only choose among them; every design keeps its own rarity and price.
    const availableRarities = rarities.filter((rarity) => foundry.designs.some((design) => design.rarity === rarity));
    const shown = foundry.designs
        .filter((design) => (typeFilter === allFilter || design.typeId === typeFilter)
            && (rarityFilter === allFilter || design.rarity === rarityFilter))
        .sort((a, b) => rarities.indexOf(a.rarity) - rarities.indexOf(b.rarity));
    const selected = shown.find((design) => design.designId === selectedId) ?? shown[0];

    function select(designId: string | null) {
        setSelectedId(designId);
        setError('');
    }

    async function buy(design: FoundryDesign) {
        setPending(true);
        setError('');

        try {
            await onBuy(design.designId);
            showNotice(`Bought ${design.name}. It is waiting in your weapon inventory.`);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <div className="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <section className="grid content-start gap-3" aria-label="Weapons for sale">
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="grid gap-1 text-sm text-muted">Weapon type
                    <Select value={typeFilter} onChange={(value) => { setTypeFilter(value); select(null); }}
                        options={[{ value: allFilter, label: 'All types' }, ...foundry.types.map((type) => ({ value: type.id, label: type.name }))]} />
                </label>
                <label className="grid gap-1 text-sm text-muted">Rarity
                    <Select value={rarityFilter} onChange={(value) => { setRarityFilter(value); select(null); }}
                        options={[{ value: allFilter, label: 'All rarities' },
                            ...availableRarities.map((rarity) => ({ value: rarity, label: capitalize(rarity), labelClassName: rarityText[rarity] }))]} />
                </label>
            </div>
            {shown.length === 0 ? <p className="text-muted">No weapons match these filters.</p>
                : <ul className="grid grid-cols-5 gap-2 sm:grid-cols-10" aria-label="Weapons for sale">
                    {shown.map((design) => <li key={design.designId} className="aspect-square">
                        <Tooltip label={`${design.name} · ${design.price.toLocaleString()} gold`} className="flex size-full"><button type="button" aria-label={`${design.name}, ${design.price.toLocaleString()} gold`}
                            aria-pressed={selected?.designId === design.designId} onClick={() => select(design.designId)}
                            className="grid size-full cursor-pointer place-items-center rounded-md border border-line bg-deep p-1 hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10">
                            <WeaponIcon icon={design.icon} rarity={design.rarity} className="size-full" />
                        </button></Tooltip>
                    </li>)}
                </ul>}
        </section>
        {selected && <>
            <div className={`grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
                <div className="grid justify-items-center gap-2 text-center">
                    <WeaponIcon icon={selected.icon} rarity={selected.rarity} className="h-32 w-40" />
                    <h3 className="text-xl font-bold wrap-anywhere"><WeaponName name={selected.name} rarity={selected.rarity} /></h3>
                    <div className="text-sm text-muted"><span className="capitalize">{selected.rarity}</span> {typeName(foundry, selected)}</div>
                </div>
                <h4 className={sectionHeading}>Weapon Stats</h4>
                <Details items={[
                    ['Base damage', selected.baseDamage],
                    ['Accuracy', `${selected.accuracy}%`],
                    ['Targeting', targetingLabel(selected)],
                ]} />
                <div className="flex flex-wrap items-center gap-3">
                    <Button variant="primary" disabled={pending || inventoryFull || gold < selected.price} onClick={() => buy(selected)}>
                        <SwapLabel current={pending ? 'Buying…' : 'Buy'} labels={['Buy', 'Buying…']} />
                    </Button>
                    <span className="text-sm font-semibold text-gold">{selected.price.toLocaleString()} gold</span>
                    {error && <ErrorText>{error}</ErrorText>}
                </div>
                {inventoryFull && <p className="text-sm text-gold" role="status">The inventory is full. Move weapons to the stash to make room.</p>}
            </div>
        </>}
    </div>;
}

const typeName = (foundry: Foundry, design: FoundryDesign) => foundry.types.find((type) => type.id === design.typeId)?.name ?? design.typeId;
const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

interface UpgradeTabProps {
    locked: ReadonlyMap<number, string>;
    foundry: Foundry;
    weapons: Weapon[];
    capacity: number;
    ships: Ship[];
    gold: number;
    onEnhance: (weaponId: number) => Promise<void>;
    initialWeaponId: number | null;
}

function UpgradeTab({ foundry, weapons, capacity, ships, locked, gold, onEnhance, initialWeaponId }: UpgradeTabProps) {
    const [selectedId, setSelectedId] = useState<number | null>(initialWeaponId);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const usable = weapons.filter((weapon) => weapon.shipId === null || ships.some((ship) => ship.id === weapon.shipId));
    const selected = usable.find((weapon) => weapon.id === selectedId) ?? usable[0];

    if (!selected) return <p className="text-muted">No owned weapons to upgrade.</p>;

    const carrier = ships.find((ship) => ship.id === selected.shipId);
    const carrierLock = carrier && locked.get(carrier.id);
    const cost = selected.enhancementCost;

    async function enhance(weapon: Weapon) {
        setPending(true);
        setError('');

        try {
            await onEnhance(weapon.id);
            showNotice(`${weapon.name} upgraded to +${weapon.enhancement + 1}.`);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <div className="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <WeaponGrid id="upgrade" title="Inventory" weapons={weapons} capacity={capacity} selectedId={selected.id}
            onSelect={(weaponId) => { setSelectedId(weaponId); setError(''); }}
            isDisabled={(weapon) => !usable.includes(weapon)}
            holderName={(weapon) => ships.find((ship) => ship.id === weapon.shipId)?.name} />
        <div className={`grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
            <div className="grid justify-items-center gap-3 text-center">
                <WeaponIcon icon={selected.icon} rarity={selected.rarity} className="h-32 w-40" />
                <div className="min-w-0">
                    <div className="text-sm capitalize text-muted">{selected.rarity} · {carrier ? <span className="normal-case">on {carrier.name}</span> : 'not equipped'}</div>
                    <h3 className="text-xl font-bold wrap-anywhere"><WeaponName name={selected.name} rarity={selected.rarity} enhancement={selected.enhancement} /></h3>
                    <div className="text-sm text-muted">Enhancement +{selected.enhancement} / {foundry.maxEnhancement}</div>
                </div>
            </div>
            <h4 className={sectionHeading}>Weapon Stats</h4>
            <Details items={[
                ['Base damage', <>{selected.baseDamage}{selected.nextBaseDamage !== null && <> → <span className="text-success">{selected.nextBaseDamage}</span></>}</>],
                ['Accuracy', `${selected.accuracy}%`],
                ['Targeting', targetingLabel(selected)],
            ]} />
            {carrierLock && <p className="text-sm text-gold" role="status">{carrierLock}: this weapon can be upgraded once its ship is back in port.</p>}
            <div className="flex flex-wrap items-center gap-3">
                <Button variant="primary" disabled={pending || carrierLock !== undefined || cost === null || gold < cost} onClick={() => enhance(selected)}>
                    <SwapLabel current={cost === null ? 'Max Level' : pending ? 'Upgrading…' : 'Upgrade'} labels={['Upgrade', 'Upgrading…', 'Max Level']} />
                </Button>
                {cost !== null && <span className="text-sm font-semibold text-gold">{cost.toLocaleString()} gold</span>}
                {error && <ErrorText>{error}</ErrorText>}
            </div>
        </div>
    </div>;
}
