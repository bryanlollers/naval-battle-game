import { useState, type CSSProperties } from 'react';
import { Volume2, VolumeX, X } from 'lucide-react';
import { Modal } from './Modal';
import { setChannelMuted, setMuted, setVolumes, useChannelMutes, useMuted, useVolumes } from './sound';
import type { Volumes } from './sound';
import { Button, rangeClass, rangeMutedClass } from './ui';
import { Tooltip } from './Tooltip';

const sliders: { key: keyof Volumes; label: string }[] = [
    { key: 'master', label: 'Master volume' },
    { key: 'music', label: 'Music volume' },
    { key: 'effects', label: 'Sound effects volume' },
];

export function VolumeMenu() {
    const volumes = useVolumes();
    const masterMuted = useMuted();
    const channelMutes = useChannelMutes();
    const [open, setOpen] = useState(false);
    const isChannelMuted = (key: keyof Volumes) => key === 'master' ? masterMuted : channelMutes[key];
    const toggleMute = (key: keyof Volumes) => key === 'master' ? setMuted(!masterMuted) : setChannelMuted(key, !channelMutes[key]);

    return <>
        <Tooltip label="Volume">
            <Button className="px-2!" aria-label="Volume" aria-haspopup="dialog" onClick={() => setOpen(true)}>
                {masterMuted ? <VolumeX className="size-5" aria-hidden="true" /> : <Volume2 className="size-5" aria-hidden="true" />}
            </Button>
        </Tooltip>
        {open && <Modal labelledBy="volume-menu-heading" onCancel={() => setOpen(false)}>
            <div className="flex items-start justify-between gap-3">
                <h2 id="volume-menu-heading" className="font-display text-xl font-bold text-gold">Volume</h2>
                <button type="button" className="cursor-pointer rounded-md p-1 text-muted hover:bg-raised hover:text-text" aria-label="Close" onClick={() => setOpen(false)}>
                    <X className="size-5" aria-hidden="true" />
                </button>
            </div>
            {sliders.map(({ key, label }) => <div key={key} className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 gap-y-1">
                <span id={`volume-menu-${key}`} className="col-start-2 flex justify-between text-sm font-medium">
                    {label}<span className="text-muted tabular-nums">{isChannelMuted(key) ? 'Muted' : `${volumes[key]}%`}</span>
                </span>
                <Tooltip label={isChannelMuted(key) ? 'Unmute' : 'Mute'}>
                    <Button className="px-2!" aria-label={`${isChannelMuted(key) ? 'Unmute' : 'Mute'} ${label.replace(' volume', '').toLowerCase()}`}
                        aria-pressed={isChannelMuted(key)} onClick={() => toggleMute(key)}>
                        {isChannelMuted(key) ? <VolumeX className="size-5" aria-hidden="true" /> : <Volume2 className="size-5" aria-hidden="true" />}
                    </Button>
                </Tooltip>
                <input type="range" min={0} max={100} step={1} value={volumes[key]} aria-labelledby={`volume-menu-${key}`}
                    className={`${rangeClass} ${isChannelMuted(key) ? rangeMutedClass : ''}`}
                    style={{ '--fill': `${volumes[key]}%` } as CSSProperties}
                    onChange={(event) => setVolumes({ ...volumes, [key]: Number(event.target.value) })} />
            </div>)}
        </Modal>}
    </>;
}
