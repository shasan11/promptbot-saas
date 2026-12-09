import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { Building2, ListPlus, Tags, Upload, UsersRound } from 'lucide-react';

const c = (name) => `tenant.admin.customers.${name}`;

export const CUSTOMERS_OVERVIEW = {
    route: c('index'),
    permissions: ['customers.view', 'companies.view', 'customers.import', 'tags.manage', 'custom_fields.manage'],
};

export const CUSTOMERS_SECTIONS = [
    { label: 'Contacts', icon: UsersRound, items: [
        { label: 'Contacts', route: c('contacts.index'), pattern: c('contacts.*'), icon: UsersRound, permission: 'customers.view' },
    ] },
    { label: 'Companies', icon: Building2, items: [
        { label: 'Companies', route: c('companies.index'), pattern: c('companies.*'), icon: Building2, permission: 'companies.view' },
    ] },
    { label: 'Imports', icon: Upload, items: [
        { label: 'Imports', route: c('imports.index'), pattern: c('imports.*'), icon: Upload, permission: 'customers.import' },
    ] },
    { label: 'Tags & fields', icon: Tags, items: [
        { label: 'Tags', route: c('tags.index'), pattern: c('tags.*'), icon: Tags, permission: 'tags.manage' },
        { label: 'Custom fields', route: c('custom-fields.index'), pattern: c('custom-fields.*'), icon: ListPlus, permission: 'custom_fields.manage' },
    ] },
];

/**
 * Every Customers page: tabs across the top (Overview, Contacts, Companies,
 * Imports, Tags & fields), no side rail and no submenu. `flush` pages draw
 * their own header inside the card.
 */
export default function CustomersShell({ flush = false, ...props }) {
    return (
        <TabbedWorkspace
            workspace="Customers"
            overview={CUSTOMERS_OVERVIEW}
            sections={CUSTOMERS_SECTIONS}
            flush={flush}
            hideHeader={flush}
            {...props}
        />
    );
}
