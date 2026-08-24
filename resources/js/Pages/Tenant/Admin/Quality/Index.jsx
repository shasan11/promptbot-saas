import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, usePage } from '@inertiajs/react';
export default function Index({ mode, scorecards, reviews, coaching, shifts, timeOff, users }) {
    const permissions = usePage().props.auth?.permissions || [],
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
        }),
        shift = useForm({
            user_id: '',
            starts_at: '',
            ends_at: '',
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
            notes: '',
        }),
        leave = useForm({ starts_on: '', ends_on: '', type: 'vacation', reason: '' });
    if (mode === 'workforce')
        return (
            <AuthenticatedLayout
                title="Workforce"
                heading="Workforce basics"
                description="Schedules, coverage, availability, and time-off without invasive monitoring."
            >
                <Head title="Workforce" />
                <div className="grid gap-5 lg:grid-cols-2">
                    {permissions.includes('workforce.manage') && (
                        <form
                            className="space-y-3 rounded-lg border bg-white p-5"
                            onSubmit={(e) => {
                                e.preventDefault();
                                shift.post(route('tenant.admin.workforce.shifts.store'));
                            }}
                        >
                            <h2 className="font-semibold">Schedule shift</h2>
                            <UserSelect form={shift} field="user_id" users={users} />
                            <FormField label="Starts">
                                <Input
                                    type="datetime-local"
                                    value={shift.data.starts_at}
                                    onChange={(e) => shift.setData('starts_at', e.target.value)}
                                />
                            </FormField>
                            <FormField label="Ends">
                                <Input
                                    type="datetime-local"
                                    value={shift.data.ends_at}
                                    onChange={(e) => shift.setData('ends_at', e.target.value)}
                                />
                            </FormField>
                            <Button type="submit" variant="brand">
                                Schedule
                            </Button>
                        </form>
                    )}
                    <form
                        className="space-y-3 rounded-lg border bg-white p-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            leave.post(route('tenant.admin.workforce.time-off.store'));
                        }}
                    >
                        <h2 className="font-semibold">Request time off</h2>
                        <FormField label="From">
                            <Input
                                type="date"
                                value={leave.data.starts_on}
                                onChange={(e) => leave.setData('starts_on', e.target.value)}
                            />
                        </FormField>
                        <FormField label="To">
                            <Input
                                type="date"
                                value={leave.data.ends_on}
                                onChange={(e) => leave.setData('ends_on', e.target.value)}
                            />
                        </FormField>
                        <FormField label="Type">
                            <Select
                                value={leave.data.type}
                                onChange={(e) => leave.setData('type', e.target.value)}
                            >
                                {['vacation', 'sick', 'personal', 'other'].map((x) => (
                                    <option key={x}>{x}</option>
                                ))}
                            </Select>
                        </FormField>
                        <Button type="submit" variant="brand">
                            Submit request
                        </Button>
                    </form>
                </div>
                <h2 className="mb-3 mt-6 font-semibold">Upcoming shifts</h2>
                <Table
                    rows={shifts}
                    columns={['user_name', 'starts_at', 'ends_at', 'timezone', 'status']}
                />
                <h2 className="mb-3 mt-6 font-semibold">Time off</h2>
                <Table
                    rows={timeOff}
                    columns={['user_name', 'starts_on', 'ends_on', 'type', 'status']}
                />
            </AuthenticatedLayout>
        );
    return (
        <AuthenticatedLayout
            title="Quality"
            heading="Quality assurance"
            description="Consistent scorecards, reviews, feedback, and coaching records."
        >
            <Head title="Quality" />
            <div className="grid gap-5 lg:grid-cols-2">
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
                                {scorecards.map((x) => (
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
            </div>
            <h2 className="mb-3 mt-6 font-semibold">Completed reviews</h2>
            <Table
                rows={reviews}
                columns={[
                    'agent_name',
                    'reviewer_name',
                    'resource_type',
                    'resource_id',
                    'total_score',
                    'reviewed_at',
                ]}
            />
        </AuthenticatedLayout>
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
function Table({ rows, columns }) {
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
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
