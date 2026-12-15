import { Account } from '../Account';

export function SignUpPage({ onComplete }: { onComplete: () => Promise<void> }) {
    return <Account page="sign-up" onComplete={onComplete} />;
}
