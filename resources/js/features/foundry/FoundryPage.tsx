import { useState } from 'react';
import { errorMessage } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import type { Ship } from '../../shared/shipData';
import { Button, Details, ErrorText, insetPanel, Panel, SwapLabel, woodTexture } from '../../shared/ui';
import { WeaponIcon } from '../../shared/WeaponIcon';
import { rarities, targetingLabel } from '../../shared/weaponData';
import { WeaponName, rarityText } from '../../shared/WeaponName';
import { Select } from '../../shared/Select';
import type { Foundry, FoundryDesign, Weapon } from '../../shared/weaponData';

interface FoundryPageProps {
    foundry: Foundry;
    weapons: Weapon[];
    /** Ships that have finished construction; weapons on other ships cannot be upgraded here. */
    ships: Ship[];
    /** Ships at sea (in battle or away on salvage), by id, with the reason: their weapons cannot be upgraded. */
    locked: ReadonlyMap<number, string>;
    gold: number;
    onBuy: (designId: string) => Promise<void>;
    onEnhance: (weaponId: number) => Promise<void>;
    /** Open on the Upgrade tab with this weapon selected, e.g. when sent from Weapons Management. */
    initialUpgradeWeaponId?: number | null;
}

const tabs = [['buy', 'Buy Weapons'], ['upgrade', 'Upgrade Weapons']] as const;
type Tab = (typeof tabs)[number][0];

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';
const listButton = 'flex w-full cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-left '
    + 'hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10';

export function FoundryPage({ foundry, weapons, ships, locked, gold, onBuy, onEnhance, initialUpgradeWeaponId = null }: FoundryPageProps) {
    const [tab, setTab] = useState<Tab>(initialUpgradeWeaponId === null ? 'buy' : 'upgrade');

    return <Panel>
        <div role="tablist" aria-label="Foundry sections" className="mb-5 flex gap-2 border-b border-line pb-3">
            {tabs.map(([id, label]) => <Button key={id} role="tab" id={`foundry-tab-${id}`} aria-selected={tab === id}
                aria-controls={`foundry-panel-${id}`} className="aria-selected:border-gold aria-selected:bg-gold/15" onClick={() => setTab(id)}>{label}</Button>)}
        </div>
        <div role="tabpanel" id={`foundry-panel-${tab}`} aria-labelledby={`foundry-tab-${tab}`}>
            {tab === 'buy'
                ? <BuyTab foundry={foundry} gold={gold} onBuy={onBuy} />
                : <UpgradeTab foundry={foundry} weapons={weapons} ships={ships} locked={locked} gold={gold} onEnhance={onEnhance} initialWeaponId={initialUpgradeWeaponId} />}
        </div>
    </Panel>;
}

const allFilter = 'all';

function BuyTab({ foundry, gold, onBuy }: { foundry: Foundry; gold: number; onBuy: (designId: string) => Promise<void> }) {
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [typeFilter, setTypeFilter] = useState(allFilter);
    const [rarityFilter, setRarityFilter] = useState(allFilter);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    // The server sends only unlocked designs. Filters only choose among them; every design keeps its own rarity and price.
    const availableRarities = rarities.filter((rarity) => foundry.designs.some((design) => design.rarity === rarity));
    const shown = foundry.designs.filter((design) => (typeFilter === allFilter || design.typeId === typeFilter)
        && (rarityFilter === allFilter || design.rarity === rarityFilter));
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

    return <div className="grid gap-4">
        <div className="grid gap-3 sm:grid-cols-2 lg:w-[32rem]">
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
        {!selected ? <p className="text-muted">No weapons match these filters.</p> : <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <ul className="relative grid max-h-[36rem] content-start gap-2 overflow-y-auto pr-1" aria-label="Weapons for sale">
                {shown.map((design) => <li key={design.designId}>
                    <button type="button" aria-pressed={selected.designId === design.designId} className={listButton}
                        onClick={() => select(design.designId)}>
                        <WeaponIcon icon={design.icon} className="h-10 w-12 shrink-0" />
                        <span className="grid min-w-0 gap-0.5">
                            <WeaponName name={design.name} rarity={design.rarity} className="font-bold" />
                            <span className="text-xs text-muted"><span className="capitalize">{design.rarity}</span> · {typeName(foundry, design)}</span>
                            <span className="text-xs text-gold">{design.price.toLocaleString()} gold</span>
                        </span>
                    </button>
                </li>)}
            </ul>
            <div className={`grid min-w-0 content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
                <div className="grid justify-items-center gap-2 text-center">
                    <WeaponIcon icon={selected.icon} className="h-40 w-52" />
                    <h3 className="text-xl font-bold"><WeaponName name={selected.name} rarity={selected.rarity} /></h3>
                    <p className="text-sm text-muted"><span className="capitalize">{selected.rarity}</span> {typeName(foundry, selected)}</p>
                </div>
                <h4 className={sectionHeading}>Stats</h4>
                <Details columns items={[
                    ['Base damage', selected.baseDamage],
                    ['Accuracy', `${selected.accuracy}%`],
                    ['Targeting', targetingLabel(selected)],
                ]} />
                <div className="flex flex-wrap items-center gap-3">
                    <Button variant="primary" disabled={pending || gold < selected.price} onClick={() => buy(selected)}>
                        <SwapLabel current={pending ? 'Buying…' : 'Buy'} labels={['Buy', 'Buying…']} />
                    </Button>
                    <span className="text-sm font-semibold text-gold">{selected.price.toLocaleString()} gold</span>
                    {error && <ErrorText>{error}</ErrorText>}
                </div>
            </div>
        </div>}
    </div>;
}

const typeName = (foundry: Foundry, design: FoundryDesign) => foundry.types.find((type) => type.id === design.typeId)?.name ?? design.typeId;
const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

interface UpgradeTabProps {
    locked: ReadonlyMap<number, string>;
    foundry: Foundry;
    weapons: Weapon[];
    ships: Ship[];
    gold: number;
    onEnhance: (weaponId: number) => Promise<void>;
    initialWeaponId: number | null;
}

function UpgradeTab({ foundry, weapons, ships, locked, gold, onEnhance, initialWeaponId }: UpgradeTabProps) {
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

    return <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
        <ul className="grid content-start gap-2" aria-label="Owned weapons">
            {usable.map((weapon) => <li key={weapon.id}>
                <button type="button" aria-pressed={selected.id === weapon.id} className={listButton}
                    onClick={() => { setSelectedId(weapon.id); setError(''); }}>
                    <WeaponIcon icon={weapon.icon} className="h-10 w-12 shrink-0" />
                    <span className="grid min-w-0 gap-0.5">
                        <WeaponName name={weapon.name} rarity={weapon.rarity} enhancement={weapon.enhancement} className="font-bold" />
                        <span className="text-xs capitalize text-muted">{weapon.rarity}</span>
                        <span className="text-xs text-muted wrap-anywhere">
                            {ships.find((ship) => ship.id === weapon.shipId)?.name ?? 'In inventory'}
                        </span>
                    </span>
                </button>
            </li>)}
        </ul>
        <div className={`grid min-w-0 content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
            <div className="flex min-w-0 items-center gap-4">
            <WeaponIcon icon={selected.icon} className="h-20 w-24 shrink-0" />
            <div className="min-w-0">
                <p className="text-sm capitalize text-muted">{selected.rarity} · {carrier ? <span className="normal-case">on {carrier.name}</span> : 'in inventory'}</p>
                <h3 className="text-xl font-bold"><WeaponName name={selected.name} rarity={selected.rarity} enhancement={selected.enhancement} /></h3>
                <p className="text-sm text-muted">Enhancement +{selected.enhancement} / {foundry.maxEnhancement}</p>
            </div>
            </div>
            <Details columns items={[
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
