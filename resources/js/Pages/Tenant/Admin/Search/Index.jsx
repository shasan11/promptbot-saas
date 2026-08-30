import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import EmptyState from '@/Components/UI/EmptyState';
import SearchInput from '@/Components/UI/SearchInput';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { HelpCircle, MessageSquareText, Search, TicketCheck, Users } from 'lucide-react';
import { useState } from 'react';

const statusTones = { open: 'brand', pending: 'warning', waiting_on_customer: 'info', resolved: 'neutral', closed: 'neutral' };

function humanize(value) {
    return String(value ?? '').replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function ResultSection({ icon: Icon, title, rows, empty, children }) {
    return (
        <section className="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-soft">
            <div className="flex items-center gap-2.5 border-b border-slate-100 px-5 py-4">
                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-brand-50 text-brand-700">
                    <Icon className="h-4 w-4" aria-hidden="true" />
                </span>
                <h2 className="text-sm font-semibold text-slate-900">{title}</h2>
                <span className="ml-auto text-xs font-medium text-slate-400">{rows.length}</span>
            </div>
            {rows.length ? <div className="divide-y divide-slate-100">{children}</div> : <p className="px-5 py-8 text-center text-sm text-slate-400">{empty}</p>}
        </section>
    );
}

export default function Index({ query, contacts, conversations, tickets, articles }) {
    const [search, setSearch] = useState(query || '');
    const hasQuery = Boolean(query);
    const totalResults = contacts.length + conversations.length + tickets.length + articles.length;

    const submit = (value = search) => router.get(route('tenant.admin.search'), value.trim() ? { q: value.trim() } : {});

    return (
        <AuthenticatedLayout title="Search">
            <Head title="Search" />

            <header className="mb-6">
                <p className="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Workspace</p>
                <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900">Search</h1>
                <p className="mt-1 text-sm text-slate-500">Contacts, conversations, tickets, and published help content, all in one place.</p>
            </header>

            <form onSubmit={(event) => { event.preventDefault(); submit(); }} className="mb-6">
                <SearchInput
                    value={search}
                    onChange={setSearch}
                    onClear={() => { setSearch(''); submit(''); }}
                    placeholder="Search by customer, subject, ticket number, or article"
                    className="max-w-2xl"
                />
            </form>

            {hasQuery && (
                <p className="mb-4 text-sm text-slate-500">
                    {totalResults ? `${totalResults} result${totalResults === 1 ? '' : 's'} for "${query}"` : `No results for "${query}"`}
                </p>
            )}

            {hasQuery ? (
                <div className="grid gap-5 md:grid-cols-2">
                    <ResultSection icon={Users} title="Contacts" rows={contacts} empty="No matching contacts.">
                        {contacts.map((contact) => (
                            <Link key={contact.public_uuid} href={route('tenant.admin.customers.contacts.show', contact.public_uuid)} className="flex items-center gap-3 px-5 py-3 transition-colors hover:bg-slate-50">
                                <Avatar name={contact.display_name} size="sm" />
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-semibold text-slate-800">{contact.display_name}</p>
                                    {contact.email && <p className="truncate text-xs text-slate-500">{contact.email}</p>}
                                </div>
                            </Link>
                        ))}
                    </ResultSection>

                    <ResultSection icon={MessageSquareText} title="Conversations" rows={conversations} empty="No matching conversations.">
                        {conversations.map((conversation) => (
                            <Link key={conversation.public_uuid} href={route('tenant.admin.inbox.show', conversation.public_uuid)} className="flex items-center justify-between gap-3 px-5 py-3 transition-colors hover:bg-slate-50">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium text-slate-800">{conversation.subject || 'Conversation'}</p>
                                    <p className="mt-0.5 truncate text-xs text-slate-500">
                                        {conversation.contact?.display_name || 'Unknown contact'}
                                        {conversation.channel?.name && ` · ${conversation.channel.name}`}
                                    </p>
                                </div>
                                {conversation.status && <Badge tone={statusTones[conversation.status] || 'neutral'}>{humanize(conversation.status)}</Badge>}
                            </Link>
                        ))}
                    </ResultSection>

                    <ResultSection icon={TicketCheck} title="Tickets" rows={tickets} empty="No matching tickets.">
                        {tickets.map((ticket) => (
                            <Link key={ticket.public_uuid} href={route('tenant.admin.tickets.show', ticket.public_uuid)} className="flex items-center gap-2.5 px-5 py-3 transition-colors hover:bg-slate-50">
                                <span className="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-slate-500">{ticket.ticket_number}</span>
                                <p className="min-w-0 truncate text-sm font-medium text-slate-800">{ticket.subject}</p>
                            </Link>
                        ))}
                    </ResultSection>

                    <ResultSection icon={HelpCircle} title="Help articles" rows={articles} empty="No matching help articles.">
                        {articles.map((article) => (
                            <Link key={article.uuid} href={route('tenant.admin.knowledge.faqs.edit', article.uuid)} className="block px-5 py-3 text-sm font-medium text-slate-800 transition-colors hover:bg-slate-50">
                                {article.question}
                            </Link>
                        ))}
                    </ResultSection>
                </div>
            ) : (
                <EmptyState icon={Search} title="Search your workspace" description="Find a customer, conversation, ticket, or help article by typing above." />
            )}
        </AuthenticatedLayout>
    );
}
