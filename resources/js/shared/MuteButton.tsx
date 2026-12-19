import { Volume2, VolumeX } from 'lucide-react';
import { setMuted, useMuted } from './sound';
import { Button } from './ui';
import { Tooltip } from './Tooltip';

/** Icon toggle for game sounds. */
export function MuteButton() {
    const muted = useMuted();

    // Matches a text button's height: its 8px vertical padding around a 20px icon in place of its 20px text line.
    // The same 8px on the sides keeps it square; important, since Button's own px-4 would otherwise win.
    return <Tooltip label={muted ? 'Unmute sounds' : 'Mute sounds'}>
        <Button className="px-2!" aria-label={muted ? 'Unmute sounds' : 'Mute sounds'} aria-pressed={muted} onClick={() => setMuted(!muted)}>
            {muted ? <VolumeX className="size-5" aria-hidden="true" /> : <Volume2 className="size-5" aria-hidden="true" />}
        </Button>
    </Tooltip>;
}
