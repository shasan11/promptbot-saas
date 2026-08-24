import Badge from '@/Components/UI/Badge';
import { Head } from '@inertiajs/react';
export default function Portal({ contact, tickets, conversations }) {
    return (
        <main className="min-h-screen bg-slate-50 px-4 py-10">
            <Head title="Support portal" />
            <div className="mx-auto max-w-4xl">
                <header className="mb-6">
                    <h1 className="text-2xl font-bold">Welcome, {contact.display_name}</h1>
                    <p className="text-sm text-slate-500">
                        Your support requests and recent conversations. This private link expires
                        automatically.
                    </p>
                </header>
                <section className="rounded-lg border bg-white">
                    <h2 className="border-b p-4 font-semibold">Tickets</h2>
                    <div className="divide-y">
                        {tickets.map((x) => (
                            <article key={x.public_uuid} className="p-4">
                                <div className="flex justify-between">
                                    <p className="font-medium">
                                        {x.ticket_number} · {x.subject}
                                    </p>
                                    <Badge tone="neutral">{x.status}</Badge>
                                </div>
                                <p className="mt-1 text-xs text-slate-500">
                                    Priority {x.priority} · updated{' '}
                                    {new Date(x.updated_at).toLocaleString()}
                                </p>
                            </article>
                        ))}
                        {tickets.length === 0 && (
                            <p className="p-6 text-sm text-slate-400">No tickets.</p>
                        )}
                    </div>
                </section>
                <section className="mt-5 rounded-lg border bg-white">
                    <h2 className="border-b p-4 font-semibold">Conversations</h2>
                    <div className="divide-y">
                        {conversations.map((x) => (
                            <article key={x.public_uuid} className="p-4">
                                <div className="flex justify-between">
                                    <p className="font-medium">
                                        {x.subject || 'Support conversation'}
                                    </p>
                                    <Badge tone="neutral">{x.status}</Badge>
                                </div>
                            </article>
                        ))}
                        {conversations.length === 0 && (
                            <p className="p-6 text-sm text-slate-400">No conversations.</p>
                        )}
                    </div>
                </section>
            </div>
        </main>
    );
}
