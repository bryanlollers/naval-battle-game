import { Settings } from 'lucide-react';
import { useNavigate } from 'react-router';
import { Button } from './ui';
import { Tooltip } from './Tooltip';

/** Square icon button that opens the settings page; sits beside the mute button. */
export function SettingsButton() {
    const navigate = useNavigate();

    // Same square sizing as MuteButton.
    return <Tooltip label="Settings">
        <Button className="px-2!" aria-label="Settings" onClick={() => navigate('/settings')}>
            <Settings className="size-5" aria-hidden="true" />
        </Button>
    </Tooltip>;
}
