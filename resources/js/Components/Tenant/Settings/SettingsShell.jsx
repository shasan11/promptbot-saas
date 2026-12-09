import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { SETTINGS_SECTIONS } from '@/Components/Tenant/Settings/settingsNavigation';

export const SETTINGS_OVERVIEW = { route: 'tenant.admin.settings.index' };

/** Every Settings page: tabs across the top, no side rail. */
export default function SettingsShell(props) {
    return <TabbedWorkspace workspace="Settings" overview={SETTINGS_OVERVIEW} sections={SETTINGS_SECTIONS} {...props} />;
}
