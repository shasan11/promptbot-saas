import { usePage } from '@inertiajs/react';

export default function useConnectionPermissions() {
    const permissions = usePage().props.auth?.permissions || [];

    return {
        can: (permission) => permissions.includes(permission),
        canAny: (...required) => required.some((permission) => permissions.includes(permission)),
    };
}
