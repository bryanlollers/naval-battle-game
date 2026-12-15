import { useEffect, useRef, type ReactNode } from 'react';
import { FrameLayers, framedBox, woodTexture } from './ui';

interface ModalProps {
    /** Id of the heading inside the modal that names it. */
    labelledBy: string;
    /** Called when the player presses Escape. */
    onCancel: () => void;
    /** Wider modal for longer content such as lists; its content scrolls when taller than the screen. */
    wide?: boolean;
    /** A modal opened over another modal uses a lighter backdrop so the two do not stack into black. */
    stacked?: boolean;
    children: ReactNode;
}

/** A framed wooden panel shown as a modal dialog over the page. Render it only while open. */
export function Modal({ labelledBy, onCancel, wide = false, stacked = false, children }: ModalProps) {
    const dialog = useRef<HTMLDialogElement>(null);

    useEffect(() => {
        const element = dialog.current;
        element?.showModal();
        return () => element?.close();
    }, []);

    return <dialog
        ref={dialog}
        aria-labelledby={labelledBy}
        className={`m-auto overflow-visible bg-transparent p-0 text-text ${wide ? 'w-[min(64rem,calc(100%-2rem))]' : 'w-[min(32rem,calc(100%-2rem))]'} `
            + (stacked ? 'backdrop:bg-black/30' : 'backdrop:bg-black/60')}
        onCancel={(event) => { event.preventDefault(); onCancel(); }}
    >
        <div className={framedBox.panel}>
            <FrameLayers frame="panel" className={`bg-surface ${woodTexture}`} />
            {/* Wide modals hold long lists, which scroll inside the frame. Narrow ones do not scroll, so dropdowns in them are not clipped. */}
            <div className={`grid gap-4 ${wide ? 'max-h-[calc(100svh-8rem)] overflow-y-auto pr-1' : ''}`}>
                {children}
            </div>
        </div>
    </dialog>;
}
