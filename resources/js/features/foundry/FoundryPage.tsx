import { useState } from 'react';
import { errorMessage } from '../../shared/request';
import type { Ship } from '../../shared/shipData';
import { Button, Details, ErrorText, NoticeText, Panel } from '../../shared/ui';
import { WeaponIcon } from '../../shared/WeaponIcon';
import { targetingLabel } from '../../shared/weaponData';
import type { Foundry, FoundryDesign, Rarity, Weapon } from '../../shared/weaponData';

interface FoundryPageProps {
    foundry: Foundry;
    weapons: Weapon[];
    /** Ships that have finished construction; weapons on other ships cannot be upgraded here. */
    ships: Ship[];
    gold: number;
    onBuy: (designId: string, rarity: string) => Promise<void>;
    onEnhance: (weaponId: number) => Promise<void>;
}

const tabs = [['buy', 'Buy Weapons'], ['upgrade', 'Upgrade Weapons']] as const;
type Tab = (typeof tabs)[number][0];

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';
const listButton = 'flex w-full cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-left '
    + 'hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10';

export function FoundryPage({ foundry, weapons, ships, gold, onBuy, onEnhance }: FoundryPageProps) {
    const [tab, setTab] = useState<Tab>('buy');

    return <Panel>
        <div role="tablist" aria-label="Foundry sections" className="mb-5 flex gap-2 border-b border-line pb-3">
            {tabs.map(([id, label]) => <Button key={id} role="tab" id={`foundry-tab-${id}`} aria-selected={tab === id}
                aria-controls={`foundry-panel-${id}`} className="aria-selected:border-gold aria-selected:bg-gold/15" onClick={() => setTab(id)}>{label}</Button>)}
        </div>
        <div role="tabpanel" id={`foundry-panel-${tab}`} aria-labelledby={`foundry-tab-${tab}`}>
            {tab === 'buy'
                ? <BuyTab foundry={foundry} gold={gold} onBuy={onBuy} />
                : <UpgradeTab foundry={foundry} weapons={weapons} ships={ships} gold={gold} onEnhance={onEnhance} />}
        </div>
    </Panel>;
}

function BuyTab({ foundry, gold, onBuy }: { foundry: Foundry; gold: number; onBuy: (designId: string, rarity: string) => Promise<void> }) {
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [rarity, setRarity] = useState<Rarity>('common');
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const selected = foundry.designs.find((design) => design.id === selectedId) ?? foundry.designs[0];
    const selectedRarity = foundry.rarities.find((entry) => entry.rarity === rarity);

    if (!selected || !selectedRarity) return <p className="text-muted">No weapons available.</p>;

    const price = selected.prices[rarity];

    async function buy(design: FoundryDesign) {
        setPending(true);
        setError('');
        setNotice('');

        try {
            await onBuy(design.id, rarity);
            setNotice(`Bought a ${rarity} ${design.name}. It is waiting in your weapon inventory.`);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <div className="grid gap-6 lg:grid-cols-[16rem_minmax(0,1fr)]">
        <ul className="grid content-start gap-2" aria-label="Weapon types">
            {foundry.designs.map((design) => <li key={design.id}>
                <button type="button" aria-pressed={selected.id === design.id} className={listButton}
                    onClick={() => { setSelectedId(design.id); setNotice(''); setError(''); }}>
                    <WeaponIcon designId={design.id} className="h-10 w-12 shrink-0" />
                    <span className="grid min-w-0 gap-0.5">
                        <strong>{design.name}</strong>
                        <span className="text-xs text-muted">{targetingLabel(design)}</span>
                        <span className="text-xs text-gold">{design.prices[rarity].toLocaleString()} gold</span>
                    </span>
                </button>
            </li>)}
        </ul>
        <div className="grid min-w-0 content-start gap-4 rounded-lg border border-line bg-deep p-4">
            <div className="grid justify-items-center gap-2">
                <WeaponIcon designId={selected.id} className="h-40 w-52" />
                <h3 className="text-xl font-bold">{selected.name}</h3>
            </div>
            <h4 className={sectionHeading} id="foundry-rarity-heading">Rarity</h4>
            <div className="flex flex-wrap gap-2" role="group" aria-labelledby="foundry-rarity-heading">
                {foundry.rarities.map((entry) => <Button key={entry.rarity} aria-pressed={rarity === entry.rarity} disabled={!entry.available}
                    title={entry.available ? undefined : `Unlocks when ${entry.unlockSea} opens`} className="capitalize"
                    onClick={() => { setRarity(entry.rarity); setNotice(''); setError(''); }}>
                    {entry.rarity}
                    {!entry.available && <span className="sr-only"> (unlocks when {entry.unlockSea} opens)</span>}
                </Button>)}
            </div>
            <ul className="grid gap-1 text-xs text-muted" aria-label="Rarity unlocks">
                {foundry.rarities.filter((entry) => !entry.available).map((entry) => <li key={entry.rarity}>
                    <span className="capitalize">{entry.rarity}</span> weapons unlock when {entry.unlockSea} opens.
                </li>)}
            </ul>
            <h4 className={sectionHeading}>Stats</h4>
            <Details columns items={[
                ['Base damage', Math.round(selected.baseDamage * selectedRarity.damageMultiplier * 10) / 10],
                ['Accuracy', `${selected.accuracy}%`],
                ['Targeting', targetingLabel(selected)],
            ]} />
            <div className="flex flex-wrap items-center gap-3">
                <Button variant="primary" disabled={pending || !selectedRarity.available || gold < price} onClick={() => buy(selected)}>
                    {pending ? 'Buying…' : `Buy for ${price.toLocaleString()} Gold`}
                </Button>
                {selectedRarity.available && gold < price && <p className="text-sm text-muted">
                    You need {(price - gold).toLocaleString()} more gold.</p>}
                {error && <ErrorText>{error}</ErrorText>}
                {notice && <NoticeText>{notice}</NoticeText>}
            </div>
        </div>
    </div>;
}

interface UpgradeTabProps {
    foundry: Foundry;
    weapons: Weapon[];
    ships: Ship[];
    gold: number;
    onEnhance: (weaponId: number) => Promise<void>;
}

function UpgradeTab({ foundry, weapons, ships, gold, onEnhance }: UpgradeTabProps) {
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const usable = weapons.filter((weapon) => weapon.shipId === null || ships.some((ship) => ship.id === weapon.shipId));
    const selected = usable.find((weapon) => weapon.id === selectedId) ?? usable[0];

    if (!selected) return <p className="text-muted">No owned weapons to upgrade.</p>;

    const carrier = ships.find((ship) => ship.id === selected.shipId);
    const cost = selected.enhancementCost;

    async function enhance(weapon: Weapon) {
        setPending(true);
        setError('');
        setNotice('');

        try {
            await onEnhance(weapon.id);
            setNotice(`${weapon.name} upgraded to +${weapon.enhancement + 1}.`);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <div className="grid gap-6 lg:grid-cols-[16rem_minmax(0,1fr)]">
        <ul className="grid content-start gap-2" aria-label="Owned weapons">
            {usable.map((weapon) => <li key={weapon.id}>
                <button type="button" aria-pressed={selected.id === weapon.id} className={listButton}
                    onClick={() => { setSelectedId(weapon.id); setNotice(''); setError(''); }}>
                    <WeaponIcon designId={weapon.designId} className="h-10 w-12 shrink-0" />
                    <span className="grid min-w-0 gap-0.5">
                        <strong>{weapon.name}</strong>
                        <span className="text-xs capitalize text-gold">{weapon.rarity} +{weapon.enhancement}</span>
                        <span className="text-xs text-muted wrap-anywhere">
                            {ships.find((ship) => ship.id === weapon.shipId)?.name ?? 'In inventory'}
                        </span>
                    </span>
                </button>
            </li>)}
        </ul>
        <div className="grid min-w-0 content-start gap-4 rounded-lg border border-line bg-deep p-4">
            <div className="flex min-w-0 items-center gap-4">
            <WeaponIcon designId={selected.designId} className="h-20 w-24 shrink-0" />
            <div className="min-w-0">
                <p className="text-sm capitalize text-muted">{selected.rarity} · {carrier ? <span className="normal-case">on {carrier.name}</span> : 'in inventory'}</p>
                <h3 className="text-xl font-bold">{selected.name} <span className="text-gold">+{selected.enhancement}</span>
                    <span className="text-sm font-normal text-muted"> / {foundry.maxEnhancement}</span></h3>
            </div>
            </div>
            <Details columns items={[
                ['Base damage', <>{selected.baseDamage}{selected.nextBaseDamage !== null && <> → <span className="text-success">{selected.nextBaseDamage}</span></>}</>],
                ['Accuracy', `${selected.accuracy}%`],
                ['Targeting', targetingLabel(selected)],
            ]} />
            <div className="flex flex-wrap items-center gap-3">
                <Button variant="primary" disabled={pending || cost === null || gold < cost} onClick={() => enhance(selected)}>
                    {cost === null ? 'Max Level' : pending ? 'Upgrading…' : `Upgrade for ${cost.toLocaleString()} Gold`}
                </Button>
                {cost !== null && gold < cost && <p className="text-sm text-muted">You need {(cost - gold).toLocaleString()} more gold.</p>}
                {error && <ErrorText>{error}</ErrorText>}
                {notice && <NoticeText>{notice}</NoticeText>}
            </div>
        </div>
    </div>;
}
