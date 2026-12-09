import Badge from '@/Components/UI/Badge';
import ModuleActions, { choices } from '@/Components/Tenant/ModuleActions';
import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import QualityShell, { QUALITY_SECTIONS } from '@/Components/Tenant/Quality/QualityShell';
import { isItemActive } from '@/Components/Tenant/Settings/settingsNavigation';
import { Head, useForm, usePage } from '@inertiajs/react';
import Coaching, { StartCoaching } from './Coaching';
const SECTIONS = QUALITY_SECTIONS.flatMap((group) => group.items);

export default function Index({ scorecards, reviews, coaching, users }) {
    const page = usePage();
    // The section comes from ?tab=, so each one can be linked to.
    const section = SECTIONS.find((item) => isItemActive(item, page.url, SECTIONS)) || SECTIONS[0];
    const tab = section.tab;
    const permissions = page.props.auth?.permissions || [],
        card = useForm({
            name: 'Support quality',
            criteria:
                'Greeting and ownership\nAccuracy and completeness\nTone and empathy\nResolution and next steps\nDocumentation',
            passing_score: 80,
        }),
        review = useForm({
            qa_scorecard_id: '',
            resource_type: 'conversation',
            resource_id: '',
            agent_id: '',
            total_score: 80,
            feedback: '',
        });
    return (
        <QualityShell title={section.label} description={section.description}>
            <Head title={`Quality · ${section.label}`} />
            {tab === 'scorecards' && (<>
                {permissions.includes('quality.manage') && (
                    <form
                        className="space-y-3 rounded-lg border bg-white p-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            card.post(route('tenant.admin.quality.scorecards.store'));
                        }}
                    >
                        <h2 className="font-semibold">Create scorecard</h2>
                        <FormField label="Name">
                            <Input
                                value={card.data.name}
                                onChange={(e) => card.setData('name', e.target.value)}
                            />
                        </FormField>
                        <FormField label="Criteria (one per line)">
                            <textarea
                                className="min-h-36 w-full rounded border p-3 text-sm"
                                value={card.data.criteria}
                                onChange={(e) => card.setData('criteria', e.target.value)}
                            />
                        </FormField>
                        <Button type="submit" variant="brand">
                            Create scorecard
                        </Button>
                    </form>
                )}
                <h2 className="mb-3 mt-6 font-semibold">Your scorecards</h2>
                <div className="grid gap-3 md:grid-cols-2">
                    {scorecards.map((scorecard) => <article className="rounded-lg border bg-white p-4" key={scorecard.public_uuid}>
                        <div className="flex items-center justify-between gap-2">
                            <h3 className="font-semibold">{scorecard.name}</h3>
                            <Badge tone={scorecard.active ? 'brand' : 'neutral'}>{scorecard.active ? 'Active' : 'Paused'}</Badge>
                        </div>
                        <p className="mt-1 text-sm text-slate-600">Version {scorecard.version} · Pass at {scorecard.passing_score}%</p>
                        {permissions.includes('quality.manage') && <ModuleActions label="scorecard" record={scorecard} routeBase="tenant.admin.quality.scorecards" edit={{
                            initial: { name: scorecard.name, criteria: scorecard.criteria.map((criterion) => criterion.name).join('\n'), passing_score: scorecard.passing_score },
                            fields: [{ name: 'name', label: 'Name', required: true }, { name: 'criteria', label: 'Criteria (one per line)', type: 'textarea', required: true }, { name: 'passing_score', label: 'Passing score', type: 'number', required: true }],
                        }} deleteMessage="This will remove the scorecard from use. Existing reviews will keep their original version." />}
                    </article>)}
                    {!scorecards.length && <p className="text-sm text-slate-600">No scorecards yet.</p>}
                </div>
            </>)}
            {tab === 'reviews' && (<>
                {permissions.includes('quality.manage') && (
                    <form
                        className="space-y-3 rounded-lg border bg-white p-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            review.post(route('tenant.admin.quality.reviews.store'));
                        }}
                    >
                        <h2 className="font-semibold">Record review</h2>
                        <FormField label="Scorecard">
                            <Select
                                value={review.data.qa_scorecard_id}
                                onChange={(e) => review.setData('qa_scorecard_id', e.target.value)}
                            >
                                <option value="">Select</option>
                                {scorecards.filter((x) => x.active).map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {x.name}
                                    </option>
                                ))}
                            </Select>
                        </FormField>
                        <UserSelect form={review} field="agent_id" users={users} />
                        <div className="grid grid-cols-2 gap-3">
                            <FormField label="Resource">
                                <Select
                                    value={review.data.resource_type}
                                    onChange={(e) =>
                                        review.setData('resource_type', e.target.value)
                                    }
                                >
                                    <option>conversation</option>
                                    <option>ticket</option>
                                </Select>
                            </FormField>
                            <FormField label="Database ID">
                                <Input
                                    type="number"
                                    value={review.data.resource_id}
                                    onChange={(e) => review.setData('resource_id', e.target.value)}
                                />
                            </FormField>
                        </div>
                        <FormField label="Score / 100">
                            <Input
                                type="number"
                                min="0"
                                max="100"
                                value={review.data.total_score}
                                onChange={(e) =>
                                    review.setData('total_score', Number(e.target.value))
                                }
                            />
                        </FormField>
                        <Button type="submit" variant="brand">
                            Save review
                        </Button>
                    </form>
                )}
            <h2 className="mb-3 mt-6 font-semibold">Completed reviews</h2>
            <Table
                rows={reviews}
                actions={permissions.includes('quality.manage') ? (record) => <ModuleActions label="review" record={record} routeBase="tenant.admin.quality.reviews" toggle={false} edit={{
                    initial: { agent_id: record.agent_id, resource_type: record.resource_type, resource_id: record.resource_id, total_score: record.total_score, feedback: record.feedback ?? '' },
                    fields: [{ name: 'agent_id', label: 'Agent', options: choices(users, 'Choose agent') }, { name: 'resource_type', label: 'Resource type', options: ['conversation', 'ticket'] },
                        { name: 'resource_id', label: 'Resource reference', required: true }, { name: 'total_score', label: 'Score / 100', type: 'number', required: true },
                        { name: 'feedback', label: 'Feedback', type: 'textarea' }],
                }}><StartCoaching review={record} /></ModuleActions> : undefined}
                columns={[
                    'agent_name',
                    'reviewer_name',
                    'scorecard_name',
                    'scorecard_version',
                    'resource_type',
                    'resource_id',
                    'total_score',
                    'reviewed_at',
                ]}
            />
            </>)}
            {tab === 'coaching' && <Coaching sessions={coaching} canManage={permissions.includes('quality.manage')} />}
        </QualityShell>
    );
}
function UserSelect({ form, field, users }) {
    return (
        <FormField label="Agent">
            <Select value={form.data[field]} onChange={(e) => form.setData(field, e.target.value)}>
                <option value="">Select agent</option>
                {users.map((x) => (
                    <option key={x.id} value={x.id}>
                        {x.name}
                    </option>
                ))}
            </Select>
        </FormField>
    );
}
function Table({ rows, columns, actions }) {
    return (
        <div className="overflow-x-auto rounded-lg border bg-white">
            <table className="min-w-full divide-y text-sm">
                <thead>
                    <tr>
                        {columns.map((x) => (
                            <th key={x} className="px-4 py-3 text-left capitalize">
                                {x.replaceAll('_', ' ')}
                            </th>
                        ))}
                        {actions && <th scope="col" className="px-4 py-3 text-left">Actions</th>}
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {rows.map((r, i) => (
                        <tr key={r.public_uuid || i}>
                            {columns.map((c) => (
                                <td key={c} className="px-4 py-3">
                                    {c === 'status' ? (
                                        <Badge tone="neutral">{r[c]}</Badge>
                                    ) : (
                                        String(r[c] ?? '')
                                    )}
                                </td>
                            ))}
                            {actions && <td className="px-4 py-3">{actions(r)}</td>}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
