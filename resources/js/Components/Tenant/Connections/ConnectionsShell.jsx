import SettingsShell from '@/Components/Tenant/Settings/SettingsShell';

/**
 * Integrations are part of Settings: their pages use the shared Settings
 * rail rather than a rail of their own, so there is one map, not two.
 */
export default function ConnectionsShell({ title, description, actions, children }) {
    return (
        <SettingsShell title={title} description={description} actions={actions} bare>
            {children}
        </SettingsShell>
    );
}
