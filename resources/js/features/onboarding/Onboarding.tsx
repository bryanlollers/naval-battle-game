import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '../../shared/ConfirmDialog';
import { FactionBadge, type Faction } from '../../shared/FactionBadge';
import { SkillIcon } from '../../shared/SkillIcon';

/** A faction with the exclusive skill its players start with. */
interface FactionOption extends Faction {
    skill: { id: string; name: string; description: string; target: 'self' | 'enemy' | 'allies' | 'enemies' };
}

const targetLabels = { self: 'Own ship', enemy: 'One enemy', allies: 'All allies', enemies: 'All enemies' } as const;
import { ImageGate, Spinner } from '../../shared/imageLoading';
import { errorMessage, post, request } from '../../shared/request';
import { SignOut } from '../../shared/SignOut';
import { AccountPanel, Button, Details, ErrorText, Field } from '../../shared/ui';

const factionClass = 'relative flex cursor-pointer items-center gap-3 rounded-md border border-line bg-ink px-3 py-2 '
    + 'has-checked:border-gold has-checked:bg-gold/10 has-focus-visible:outline-2 has-focus-visible:outline-gold';

/** onSignOut is called after the player signs out from this page. */
export function Onboarding({ onComplete, onSignOut }: { onComplete: () => Promise<void>; onSignOut: () => Promise<void> }) {
    const [name, setName] = useState('');
    const [factions, setFactions] = useState<FactionOption[] | null>(null);
    const [faction, setFaction] = useState('');
    const [confirming, setConfirming] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        const controller = new AbortController();
        request<{ factions: FactionOption[] }>('/api/onboarding/factions', { signal: controller.signal })
            .then((result) => {
                setFactions(result.factions);
                // The first faction starts selected, so the details panel is never empty.
                setFaction((current) => current || (result.factions[0]?.id ?? ''));
            })
            .catch((failure) => {
                if (!controller.signal.aborted) setError(errorMessage(failure));
            });
        return () => controller.abort();
    }, []);

    const chosen = factions?.find((entry) => entry.id === faction);

    function reviewChoices(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setName(name.trim().replace(/ +/g, ' '));
        setError('');
        setConfirming(true);
    }

    /** Errors are shown inside the dialog, which stays open. */
    async function join() {
        await post('/api/onboarding', { name, faction, confirmed: true });
        await onComplete();
    }

    return (
        <div className="grid gap-4">
            <AccountPanel wide aria-labelledby="onboarding-heading">
                <h1 id="onboarding-heading" className="text-2xl font-bold">Create Your Player</h1>
                {confirming && chosen && (
                    <ConfirmDialog title="Confirm Player and Faction" confirmLabel="Confirm" pendingLabel="Confirming…"
                        onConfirm={join} onClose={() => setConfirming(false)}>
                        <Details items={[['Player name', name], ['Faction', <span className="flex items-center gap-2">
                            <FactionBadge faction={chosen} className="w-14" />{chosen.name}
                        </span>]]} />
                    </ConfirmDialog>
                )}
                    <form className="grid gap-4" onSubmit={reviewChoices}>
                        <div className="grid w-full max-w-sm gap-1">
                            <Field label="Player name" autoComplete="nickname" value={name} onChange={(event) => setName(event.target.value)}
                                required minLength={3} maxLength={24} aria-describedby="name-rules" />
                            <p id="name-rules" className="text-xs text-muted">3–24 characters. Use letters, digits, spaces, hyphens, or underscores. Start and end with a letter or digit.</p>
                        </div>
                        <fieldset className="grid gap-2" aria-describedby="faction-note">
                            <legend className="mb-1 text-sm font-medium">Faction</legend>
                            <p id="faction-note" className="text-xs text-muted">Your faction sets your colors and banner, and grants one exclusive captain skill that is always ready in battle. Every faction sails the same ships with the same strength.</p>
                            {/* Once the factions arrive, the cards wait together until their badges and skill icons have loaded. */}
                            {factions === null ? !error && <Spinner className="size-6 justify-self-center" /> : <ImageGate inline label="Loading the factions…">
                                <div className="grid gap-3 md:grid-cols-3">
                                    <div className="grid content-start gap-2">{factions.map((entry) => (
                                        <label key={entry.id} className={factionClass}>
                                            <input className="sr-only" name="faction" type="radio" value={entry.id} required
                                                checked={faction === entry.id} onChange={() => setFaction(entry.id)} aria-describedby="faction-details" />
                                            <FactionBadge faction={entry} className="block size-10" />
                                            <span className="min-w-0 flex-1 text-left font-semibold leading-tight">{entry.name}</span>
                                        </label>
                                    ))}</div>
                                    {/* Every faction's details share one grid cell, so the panel keeps the tallest one's height. */}
                                    <div id="faction-details" className="grid rounded-md border border-line bg-ink p-4 md:col-span-2" aria-live="polite">
                                        {factions.map((entry) => (
                                            <div key={entry.id} className={`col-start-1 row-start-1 flex flex-col gap-3 ${entry.id === faction ? '' : 'invisible'}`}>
                                                <div className="flex items-center gap-4">
                                                    <FactionBadge faction={entry} className="w-28" />
                                                    <div className="grid gap-1">
                                                        <h2 className="text-xl font-bold">{entry.name}</h2>
                                                        <p className="text-sm italic text-gold">{entry.motto}</p>
                                                    </div>
                                                </div>
                                                <p className="text-sm text-muted">{entry.description}</p>
                                                {/* Pushed to the bottom so the skill card and button line up across factions.
                                                    Every skill shares the card's grid cell, so the card keeps the tallest skill's height. */}
                                                <div className="mt-auto grid rounded-md border border-line p-3 text-sm">{factions.map((other) => (
                                                    <div key={other.id} className={`col-start-1 row-start-1 flex items-start gap-4 ${other.id === entry.id ? '' : 'invisible'}`}>
                                                        <SkillIcon skillId={other.skill.id} className="size-16 shrink-0" />
                                                        <div className="grid gap-1">
                                                            <strong className="text-gold">{other.skill.name} <span className="font-normal text-muted">· {targetLabels[other.skill.target]}</span></strong>
                                                            <span className="font-body text-muted">{other.skill.description}</span>
                                                        </div>
                                                    </div>
                                                ))}</div>
                                                <Button variant="primary" type="submit" className="self-start">Join Faction</Button>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            </ImageGate>}
                        </fieldset>
                        {error && <ErrorText>{error}</ErrorText>}
                    </form>
            </AccountPanel>
            <div className="flex justify-center"><SignOut link onComplete={onSignOut} /></div>
        </div>
    );
}
