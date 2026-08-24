import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
export default function Index({ query, contacts, conversations, tickets, articles }) {
    const groups = [
        [
            'Contacts',
            contacts,
            (x) => route('tenant.admin.customers.contacts.show', x.public_uuid),
            (x) => x.display_name,
        ],
        [
            'Conversations',
            conversations,
            (x) => route('tenant.admin.inbox.show', x.public_uuid),
            (x) => x.subject || 'Conversation',
        ],
        [
            'Tickets',
            tickets,
            (x) => route('tenant.admin.tickets.show', x.public_uuid),
            (x) => `${x.ticket_number} — ${x.subject}`,
        ],
        [
            'Help articles',
            articles,
            (x) => route('tenant.admin.knowledge.faqs.edit', x.uuid),
            (x) => x.question,
        ],
    ];
    return (
        <AuthenticatedLayout
            title="Search"
            heading="Global search"
            description="Contacts, conversations, tickets, and published help content."
        >
            <Head title="Search" />
            <form
                className="mb-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get(route('tenant.admin.search'), {
                        q: new FormData(e.currentTarget).get('q'),
                    });
                }}
            >
                <input
                    autoFocus
                    name="q"
                    defaultValue={query}
                    className="w-full max-w-2xl rounded-lg border px-4 py-3"
                    placeholder="Search by customer, subject, ticket number, or article"
                />
            </form>
            <div className="grid gap-5 md:grid-cols-2">
                {groups.map(([title, rows, url, label]) => (
                    <section key={title} className="rounded-lg border bg-white p-5">
                        <h2 className="font-semibold">
                            {title} <span className="text-slate-400">({rows.length})</span>
                        </h2>
                        <div className="mt-3 divide-y">
                            {rows.map((x, i) => (
                                <Link
                                    key={x.public_uuid || x.uuid || i}
                                    className="block py-3 text-sm text-brand-700 hover:underline"
                                    href={url(x)}
                                >
                                    {label(x)}
                                </Link>
                            ))}
                            {rows.length === 0 && (
                                <p className="py-5 text-sm text-slate-400">No matches.</p>
                            )}
                        </div>
                    </section>
                ))}
            </div>
        </AuthenticatedLayout>
    );
}
