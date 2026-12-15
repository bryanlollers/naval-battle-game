import { useState } from 'react';
import { errorMessage, post } from './request';
import { Button, ErrorText } from './ui';

/** `link` shows it as underlined text instead of a button. */
export function SignOut({ onComplete, link = false }: { onComplete: () => Promise<void>; link?: boolean }) {
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');

    async function signOut() {
        setPending(true);
        setError('');

        try {
            await post('/sign-out');
            await onComplete();
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <div className="flex items-center gap-3">
        {error && <ErrorText>{error}</ErrorText>}
        {link
            ? <button type="button" className="cursor-pointer text-sm text-muted underline underline-offset-2 hover:text-text disabled:cursor-default disabled:opacity-60"
                onClick={() => void signOut()} disabled={pending}>{pending ? 'Signing out…' : 'Sign out'}</button>
            : <Button onClick={() => void signOut()} disabled={pending}>{pending ? 'Signing Out…' : 'Sign Out'}</Button>}
    </div>;
}
