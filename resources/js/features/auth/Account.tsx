import { useState } from 'react';
import type { FormEvent } from 'react';
import { Link } from 'react-router';
import { errorMessage, post } from '../../shared/request';
import { AccountPanel, Button, ErrorText, Field, SwapLabel } from '../../shared/ui';

export function Account({ page, onComplete }: { page: 'sign-in' | 'sign-up'; onComplete: () => Promise<void> }) {
    const signup = page === 'sign-up';
    const title = signup ? 'Sign Up' : 'Sign In';
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const fields = Object.fromEntries(new FormData(event.currentTarget));
        setError('');
        setPending(true);

        try {
            await post('/' + page, fields);
            await onComplete();
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return (
        <AccountPanel aria-labelledby="account-heading">
            <h1 id="account-heading" className="text-2xl font-bold">{title}</h1>
            <form className="grid gap-4" onSubmit={submit}>
                <Field label="Email" name="email" type="email" autoComplete="email" maxLength={255} required />
                <Field label="Password" name="password" type="password" autoComplete={signup ? 'new-password' : 'current-password'}
                    minLength={signup ? 8 : undefined} required />
                {signup && <Field label="Confirm password" name="password_confirmation" type="password" autoComplete="new-password" required />}
                {error && <ErrorText>{error}</ErrorText>}
                <Button type="submit" variant="primary" disabled={pending}><SwapLabel current={pending ? 'Please Wait…' : title} labels={[title, 'Please Wait…']} /></Button>
            </form>
            {signup ? <p className="text-sm text-muted">Already have an account? <Link to="/sign-in">Sign in</Link></p> : <p className="text-sm text-muted">New to Naval Battle? <Link to="/sign-up">Sign up</Link></p>}
        </AccountPanel>
    );
}
