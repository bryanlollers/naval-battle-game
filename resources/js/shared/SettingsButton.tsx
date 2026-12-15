import { Settings } from 'lucide-react';
import { useNavigate } from 'react-router';
import { Button } from './ui';

/** Square icon button that opens the settings page; sits beside the mute button. */
export function SettingsButton() {
    const navigate = useNavigate();

    // Same square sizing as MuteButton.
    return <Button className="px-2!" aria-label="Settings" title="Settings" onClick={() => navigate('/settings')}>
        <Settings className="size-5" aria-hidden="true" />
    </Button>;
}
