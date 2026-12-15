import { Account } from '../Account';

export function SignInPage({ onComplete }: { onComplete: () => Promise<void> }) {
    return <Account page="sign-in" onComplete={onComplete} />;
}
