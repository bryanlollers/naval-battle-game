import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { FactionBadge, factionAccent, type Faction } from '../../shared/FactionBadge';
import { Spinner } from '../../shared/imageLoading';
import { errorMessage, post, request } from '../../shared/request';
import { SignOut } from '../../shared/SignOut';
import { AccountPanel, Button, Details, ErrorText, Field } from '../../shared/ui';

const factionClass = 'flex cursor-pointer items-start gap-3 rounded-md border border-line border-l-4 bg-ink p-3 '
    + 'has-checked:border-gold has-checked:bg-gold/10 has-focus-visible:outline-2 has-focus-visible:outline-gold';

/** onSignOut is called after the player signs out from this page. */
export function Onboarding({ onComplete, onSignOut }: { onComplete: () => Promise<void>; onSignOut: () => Promise<void> }) {
    const [name, setName] = useState('');
    const [factions, setFactions] = useState<Faction[] | null>(null);
    const [faction, setFaction] = useState('');
    const [review, setReview] = useState(false);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const heading = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        if (review) heading.current?.focus();
    }, [review]);

    useEffect(() => {
        const controller = new AbortController();
        request<{ factions: Faction[] }>('/api/onboarding/factions', { signal: controller.signal })
            .then((result) => setFactions(result.factions))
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
        setReview(true);
    }

    async function confirm(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setError('');
        setPending(true);

        try {
            await post('/api/onboarding', { name, faction, confirmed: true });
            await onComplete();
        } catch (failure) {
            setError(errorMessage(failure));
            setReview(false);
        } finally {
            setPending(false);
        }
    }

    return (
        <div className="grid gap-4">
            <AccountPanel wide={!review} aria-labelledby="onboarding-heading">
                <h1 id="onboarding-heading" className="text-2xl font-bold outline-none" ref={heading} tabIndex={-1}>{review ? 'Confirm Your Choices' : 'Create Your Player'}</h1>
                {review ? (
                    <form className="grid gap-4" onSubmit={confirm}>
                        <Details items={[['Player name', name], ['Faction', chosen && <span className="flex items-center gap-2">
                            <FactionBadge faction={chosen} className="w-10" />{chosen.name}
                        </span>]]} />
                        <div className="flex flex-wrap gap-2">
                            <Button onClick={() => setReview(false)} disabled={pending}>Edit</Button>
                            <Button variant="primary" type="submit" disabled={pending}>{pending ? 'Confirming…' : 'Confirm'}</Button>
                        </div>
                    </form>
                ) : (
                    <form className="grid gap-4" onSubmit={reviewChoices}>
                        <div className="grid w-full max-w-sm gap-1">
                            <Field label="Player name" autoComplete="nickname" value={name} onChange={(event) => setName(event.target.value)}
                                required minLength={3} maxLength={24} aria-describedby="name-rules" />
                            <p id="name-rules" className="text-xs text-muted">3–24 characters. Use letters, digits, spaces, hyphens, or underscores. Start and end with a letter or digit.</p>
                        </div>
                        <fieldset className="grid gap-2 sm:grid-cols-2" aria-describedby="faction-note">
                            <legend className="mb-1 text-sm font-medium">Faction</legend>
                            <p id="faction-note" className="text-xs text-muted sm:col-span-2">Your faction sets your colors and banner. Every faction sails the same ships with the same strength.</p>
                            {factions === null ? !error && <Spinner className="size-6 justify-self-center sm:col-span-2" /> : factions.map((entry) => (
                                <label key={entry.id} className={`${factionClass} ${factionAccent[entry.id] ?? ''}`}>
                                    <input className="sr-only" name="faction" type="radio" value={entry.id} required
                                        checked={faction === entry.id} onChange={() => setFaction(entry.id)} aria-describedby={`faction-${entry.id}`} />
                                    <FactionBadge faction={entry} className="w-14" />
                                    <span className="grid gap-1">
                                        <span className="font-semibold">{entry.name}</span>
                                        <span id={`faction-${entry.id}`} className="grid gap-1 text-xs text-muted">
                                            <span className="italic text-gold">{entry.motto}</span>
                                            <span>{entry.description}</span>
                                        </span>
                                    </span>
                                </label>
                            ))}
                        </fieldset>
                        {error && <ErrorText>{error}</ErrorText>}
                        <Button variant="primary" type="submit" className="justify-self-start" disabled={factions === null}>Review Choices</Button>
                    </form>
                )}
            </AccountPanel>
            <div className="flex justify-center"><SignOut link onComplete={onSignOut} /></div>
        </div>
    );
}
