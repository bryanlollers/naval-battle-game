import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { errorMessage, post } from '../../shared/request';
import { SignOut } from '../../shared/SignOut';
import { AccountPanel, Button, Details, ErrorText, Field, radioClass } from '../../shared/ui';

type Faction = 'naval' | 'pirate';

const factionClass = 'flex cursor-pointer items-center gap-2 rounded-md border border-line bg-ink px-3 py-2 has-checked:border-gold has-checked:bg-gold/10';

/** onSignOut is called after the player signs out from this page. */
export function Onboarding({ onComplete, onSignOut }: { onComplete: () => Promise<void>; onSignOut: () => Promise<void> }) {
    const [name, setName] = useState('');
    const [faction, setFaction] = useState<Faction | ''>('');
    const [review, setReview] = useState(false);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const heading = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        if (review) heading.current?.focus();
    }, [review]);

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
            <AccountPanel aria-labelledby="onboarding-heading">
                <h1 id="onboarding-heading" className="text-2xl font-bold outline-none" ref={heading} tabIndex={-1}>{review ? 'Confirm Your Choices' : 'Create Your Player'}</h1>
                {review ? (
                    <form className="grid gap-4" onSubmit={confirm}>
                        <Details items={[['Player name', name], ['Faction', faction === 'naval' ? 'Naval' : 'Pirate']]} />
                        <div className="flex flex-wrap gap-2">
                            <Button onClick={() => setReview(false)} disabled={pending}>Edit</Button>
                            <Button variant="primary" type="submit" disabled={pending}>{pending ? 'Confirming…' : 'Confirm'}</Button>
                        </div>
                    </form>
                ) : (
                    <form className="grid gap-4" onSubmit={reviewChoices}>
                        <div className="grid gap-1">
                            <Field label="Player name" autoComplete="nickname" value={name} onChange={(event) => setName(event.target.value)}
                                required minLength={3} maxLength={24} aria-describedby="name-rules" />
                            <p id="name-rules" className="text-xs text-muted">3–24 characters. Use letters, digits, spaces, hyphens, or underscores. Start and end with a letter or digit.</p>
                        </div>
                        <fieldset className="grid grid-cols-2 gap-2">
                            <legend className="mb-1 text-sm font-medium">Faction</legend>
                            <label className={factionClass}><input className={radioClass} name="faction" type="radio" value="naval" required checked={faction === 'naval'} onChange={() => setFaction('naval')} /> Naval</label>
                            <label className={factionClass}><input className={radioClass} name="faction" type="radio" value="pirate" checked={faction === 'pirate'} onChange={() => setFaction('pirate')} /> Pirate</label>
                        </fieldset>
                        {error && <ErrorText>{error}</ErrorText>}
                        <Button variant="primary" type="submit">Review Choices</Button>
                    </form>
                )}
            </AccountPanel>
            <div className="flex justify-center"><SignOut link onComplete={onSignOut} /></div>
        </div>
    );
}
