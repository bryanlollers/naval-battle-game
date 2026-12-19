import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { Modal } from '../../shared/Modal';

export function StopModal({ id, title, onClose, children }: { id: string; title: string; onClose: () => void; children: ReactNode }) {
    return <Modal labelledBy={id} onCancel={onClose}>
        <div className="flex items-start justify-between gap-3">
            <h2 id={id} className="font-display text-xl font-bold text-gold">{title}</h2>
            <button type="button" className="cursor-pointer rounded-md p-1 text-muted hover:bg-raised hover:text-text" aria-label="Close" onClick={onClose}>
                <X className="size-5" aria-hidden="true" />
            </button>
        </div>
        {children}
    </Modal>;
}
