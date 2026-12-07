import Pagination from '@/Components/UI/Pagination';
import { Link } from '@inertiajs/react';

export default function ContactMembershipTable({ contacts, empty }) {
    return (
        <div className="overflow-hidden rounded-xl border bg-white">
            {contacts.data.length ? <>
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-slate-600">
                            <tr>{['Name', 'Email', 'Status'].map((label) => <th className="px-4 py-3" key={label} scope="col">{label}</th>)}</tr>
                        </thead>
                        <tbody className="divide-y">
                            {contacts.data.map((contact) => (
                                <tr key={contact.public_uuid}>
                                    <td className="px-4 py-3"><Link className="font-semibold text-brand-700" href={route('tenant.admin.customers.contacts.show', contact.public_uuid)}>{contact.display_name}</Link></td>
                                    <td className="px-4 py-3">{contact.email || '—'}</td>
                                    <td className="px-4 py-3 capitalize">{contact.status}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="border-t px-4 py-3"><Pagination links={contacts.links} /></div>
            </> : <p className="p-5 text-sm text-slate-600">{empty}</p>}
        </div>
    );
}
