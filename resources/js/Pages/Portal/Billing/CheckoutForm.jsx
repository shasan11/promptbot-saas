import Panel from '@/Components/Portal/Panel';
import PortalLayout from '@/Layouts/PortalLayout';
import { useEffect, useRef } from 'react';

// Some providers (eSewa) take a signed form POST rather than a redirect.
export default function CheckoutForm({ provider, action, fields }) {
    const form = useRef(null);

    useEffect(() => {
        form.current?.submit();
    }, []);

    return (
        <PortalLayout title="Redirecting to payment">
            <Panel>
                <form ref={form} method="POST" action={action} className="space-y-4 text-center">
                    {Object.entries(fields).map(([name, value]) => <input key={name} type="hidden" name={name} value={value} />)}
                    <p className="text-sm text-slate-600">Taking you to {provider || 'the payment page'}…</p>
                    <button type="submit" className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Continue to {provider || 'payment'}</button>
                </form>
            </Panel>
        </PortalLayout>
    );
}
