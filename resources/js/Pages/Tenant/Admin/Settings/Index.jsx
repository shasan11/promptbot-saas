import SettingsShell from '@/Components/Tenant/Settings/SettingsShell';
import WorkspaceDirectory from '@/Components/Tenant/WorkspaceDirectory';
import { SETTINGS_SECTIONS } from '@/Components/Tenant/Settings/settingsNavigation';
import { Head } from '@inertiajs/react';

/** Settings → Overview: every area and page, each with what it is for. */
export default function Index() {
    return (
        <SettingsShell
            bare
            title="Settings"
            description="Everything you can configure in this workspace, grouped by area. Open an area from the tabs above, or go straight to a page below."
        >
            <Head title="Settings" />
            <WorkspaceDirectory sections={SETTINGS_SECTIONS} />
        </SettingsShell>
    );
}
