import { useEffect, useState, type CSSProperties, type FormEvent } from 'react';
import { errorMessage, request } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import { Volume2, VolumeX } from 'lucide-react';
import { defaultVolumes, setChannelMuted, setMuted, setVolumes, useChannelMutes, useMuted, useVolumes } from '../../shared/sound';
import type { Volumes } from '../../shared/sound';
import { Button, ErrorText, Field, inputClass, Panel, rangeClass, rangeMutedClass, SwapLabel } from '../../shared/ui';
import { Tooltip } from '../../shared/Tooltip';

interface SettingsPageProps {
    playerName: string;
    /** Called with the saved name after a rename. */
    onRename: (name: string) => void;
}

const sliders: { key: keyof Volumes; label: string }[] = [
    { key: 'master', label: 'Master volume' },
    { key: 'music', label: 'Music volume' },
    { key: 'effects', label: 'Sound effects volume' },
];

export function SettingsPage({ playerName, onRename }: SettingsPageProps) {
    const savedVolumes = useVolumes();
    const masterMuted = useMuted();
    const channelMutes = useChannelMutes();
    const isChannelMuted = (key: keyof Volumes) => key === 'master' ? masterMuted : channelMutes[key];
    const toggleMute = (key: keyof Volumes) => key === 'master' ? setMuted(!masterMuted) : setChannelMuted(key, !channelMutes[key]);
    const [email, setEmail] = useState('');
    const [name, setName] = useState(playerName);
    const [volumes, setDraftVolumes] = useState(savedVolumes);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        const controller = new AbortController();
        request<{ email: string }>('/api/settings', { signal: controller.signal })
            .then((result) => {
                if (!controller.signal.aborted) setEmail(result.email);
            })
            .catch((failure: unknown) => {
                if (!controller.signal.aborted) setError(errorMessage(failure));
            });
        return () => controller.abort();
    }, []);

    async function save(event: FormEvent) {
        event.preventDefault();
        setPending(true);
        setError('');
        try {
            if (name.trim() !== playerName) {
                const result = await request<{ name: string }>('/api/player', { method: 'PATCH', data: { name } });
                setName(result.name);
                onRename(result.name);
            }
            setVolumes(volumes);
            showNotice('Settings saved.');
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <Panel>
        <form className="grid gap-6" onSubmit={(event) => void save(event)}>
            <section className="grid w-full max-w-sm gap-4" aria-labelledby="settings-account">
                <h2 id="settings-account" className="text-xl font-bold">Account</h2>
                <label className="grid gap-1 text-sm font-medium">
                    Email
                    <Tooltip label="Your email cannot be changed" className="flex">
                        <input className={`${inputClass} cursor-not-allowed border-line/50! bg-surface! text-muted! focus:border-line/50!`} type="email" value={email}
                            placeholder={email ? undefined : 'Loading…'} readOnly aria-readonly="true" />
                    </Tooltip>
                </label>
                <Field label="Player name" value={name} onChange={(event) => setName(event.target.value)}
                    minLength={3} maxLength={24} required disabled={pending} autoComplete="off" />
            </section>

            <section className="grid gap-4 border-t border-line/50 pt-6" aria-labelledby="settings-volume">
                <h2 id="settings-volume" className="text-xl font-bold">Volume</h2>
                {sliders.map(({ key, label }) => <div key={key} className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 gap-y-1">
                    <span id={`volume-${key}`} className="col-start-2 flex justify-between text-sm font-medium">
                        {label}<span className="text-muted tabular-nums">{isChannelMuted(key) ? 'Muted' : `${volumes[key]}%`}</span>
                    </span>
                    <Tooltip label={isChannelMuted(key) ? 'Unmute' : 'Mute'}>
                        <Button className="px-2!" aria-label={`${isChannelMuted(key) ? 'Unmute' : 'Mute'} ${label.replace(' volume', '').toLowerCase()}`}
                            aria-pressed={isChannelMuted(key)} onClick={() => toggleMute(key)}>
                            {isChannelMuted(key) ? <VolumeX className="size-5" aria-hidden="true" /> : <Volume2 className="size-5" aria-hidden="true" />}
                        </Button>
                    </Tooltip>
                    <input type="range" min={0} max={100} step={1} value={volumes[key]} disabled={pending} aria-labelledby={`volume-${key}`}
                        className={`${rangeClass} ${isChannelMuted(key) ? rangeMutedClass : ''}`}
                        style={{ '--fill': `${volumes[key]}%` } as CSSProperties}
                        onChange={(event) => setDraftVolumes({ ...volumes, [key]: Number(event.target.value) })} />
                </div>)}
            </section>

            <div className="grid gap-2 border-t border-line/50 pt-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Button disabled={pending} onClick={() => setDraftVolumes(defaultVolumes)}>Reset to Defaults</Button>
                    <Button type="submit" variant="primary" disabled={pending}><SwapLabel current={pending ? 'Saving…' : 'Save'} labels={['Save', 'Saving…']} /></Button>
                </div>
                {error && <ErrorText>{error}</ErrorText>}
            </div>
        </form>
    </Panel>;
}
