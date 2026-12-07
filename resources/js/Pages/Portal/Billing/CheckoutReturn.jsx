import Money from '@/Components/Portal/Money';
import Panel from '@/Components/Portal/Panel';
import PortalLayout from '@/Layouts/PortalLayout';
import { Link } from '@inertiajs/react';

const MESSAGES = {
    succeeded: ['Payment received', 'Thank you. The invoice has been updated.', 'text-emerald-700'],
    processing: ['Payment processing', 'The payment provider is still confirming this payment. The invoice updates as soon as it is confirmed.', 'text-amber-700'],
    canceled: ['Payment canceled', 'No payment was taken. You can try again from the invoice.', 'text-slate-700'],
    failed: ['Payment failed', 'The payment did not go through. You can try again from the invoice.', 'text-rose-700'],
};

const WAITING = ['Waiting for confirmation', 'We have not received confirmation from the payment provider yet. If you completed the payment, the invoice updates within a few minutes.', 'text-amber-700'];

export default function CheckoutReturn({ status, provider, amount, currency, invoice }) {
    const [title, body, tone] = MESSAGES[status] || WAITING;

    return (
        <PortalLayout title={title}>
            <Panel>
                <div className="space-y-3 text-center">
                    <h2 className={`text-xl font-bold ${tone}`}>{title}</h2>
                    <p className="text-sm text-slate-600">{body}</p>
                    <p className="text-sm text-slate-500">
                        <Money value={amount} currency={currency} />
                        {provider && <> via {provider}</>}
                        {invoice && <> for invoice {invoice.number}</>}
                    </p>
                    <div className="flex justify-center gap-2 pt-2">
                        {invoice && <Link href={route('portal.billing.invoices.show', invoice.id)} className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">View invoice</Link>}
                        <Link href={route('portal.billing.payments')} className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold">Payments</Link>
                    </div>
                </div>
            </Panel>
        </PortalLayout>
    );
}
