import { useState } from 'react';
import { errorMessage, post } from '../../shared/request';
import { Button, ErrorText } from '../../shared/ui';

export function SignOut({ onComplete }: { onComplete: () => Promise<void> }) {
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
        <Button onClick={() => void signOut()} disabled={pending}>{pending ? 'Signing Out…' : 'Sign Out'}</Button>
    </div>;
}
