import { useId, useState, type ReactNode } from 'react';
import { Modal } from './Modal';
import { errorMessage } from './request';
import { Button, ErrorText, SwapLabel } from './ui';

interface ConfirmDialogProps {
    title: string;
    /** Confirm button text, in title case. */
    confirmLabel: string;
    /** Confirm button text while the action runs, e.g. "Disbanding…". */
    pendingLabel: string;
    /** Style destructive actions with the red confirm button. */
    destructive?: boolean;
    /** Runs on confirm; the dialog stays open and shows the error if it fails. */
    onConfirm: () => Promise<void>;
    onClose: () => void;
    /** The question or explanation shown to the player. */
    children: ReactNode;
}

/** The game's replacement for window.confirm. Render it only while open. */
export function ConfirmDialog({ title, confirmLabel, pendingLabel, destructive = false, onConfirm, onClose, children }: ConfirmDialogProps) {
    const headingId = useId();
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');

    async function confirm() {
        setPending(true);
        setError('');
        try {
            await onConfirm();
        } catch (failure) {
            setError(errorMessage(failure));
            setPending(false);
        }
    }

    return <Modal labelledBy={headingId} onCancel={() => { if (!pending) onClose(); }}>
        <h2 id={headingId} className="font-display text-xl font-bold text-gold">{title}</h2>
        <div className="font-body text-muted">{children}</div>
        {error && <ErrorText>{error}</ErrorText>}
        <div className="flex justify-end gap-2">
            <Button disabled={pending} onClick={onClose}>Cancel</Button>
            <Button variant={destructive ? 'confirm' : 'primary'} disabled={pending} onClick={() => void confirm()}>
                <SwapLabel current={pending ? pendingLabel : confirmLabel} labels={[confirmLabel, pendingLabel]} />
            </Button>
        </div>
    </Modal>;
}
