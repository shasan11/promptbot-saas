import EngagementShell from '@/Components/Tenant/Engagement/EngagementShell';
import Pagination from '@/Components/UI/Pagination';
import { Head, Link } from '@inertiajs/react';

export default function FormSubmissions({ form, labels, submissions }) {
    return (
        <EngagementShell title="Form submissions" heading={form.name}>
            <Head title={`${form.name} submissions`} />
            <Link className="mb-4 inline-block text-sm font-semibold text-brand-700" href={route('tenant.admin.experience.index')}>Back to forms</Link>
            <section className="space-y-3">
                <h2 className="font-semibold">Submissions ({submissions.total})</h2>
                {!submissions.data.length && <p className="rounded-xl border bg-white p-5 text-sm text-slate-600">This form has no submissions yet.</p>}
                {submissions.data.map((submission) => (
                    <details key={submission.public_uuid} className="rounded-xl border bg-white">
                        <summary className="cursor-pointer px-4 py-3 text-sm font-medium">
                            {submission.contact_name || 'Form submission'} <span className="font-normal text-slate-600">· {new Date(submission.submitted_at).toLocaleString()} · {submission.status}</span>
                        </summary>
                        <div className="space-y-3 border-t p-4 text-sm">
                            <div className="flex flex-wrap gap-4 font-semibold text-brand-700">
                                {submission.ticket_uuid && <Link href={route('tenant.admin.tickets.show', submission.ticket_uuid)}>{submission.ticket_number}</Link>}
                                {submission.contact_uuid && <Link href={route('tenant.admin.customers.contacts.show', submission.contact_uuid)}>View contact</Link>}
                            </div>
                            <dl className="grid gap-3 sm:grid-cols-2">
                                {Object.entries(submission.payload).map(([key, value]) => (
                                    <div key={key} className="min-w-0">
                                        <dt className="font-medium">{labels[key] ?? key}</dt>
                                        <dd className="break-words whitespace-pre-wrap text-slate-600">
                                            {value?.file ? <a className="font-semibold text-brand-700" href={route('tenant.admin.experience.forms.attachments.download', [form.public_uuid, value.file])}>{value.name}</a>
                                                : typeof value === 'boolean' ? (value ? 'Yes' : 'No') : (value == null ? '—' : String(value))}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    </details>
                ))}
                <Pagination links={submissions.links} />
            </section>
        </EngagementShell>
    );
}
