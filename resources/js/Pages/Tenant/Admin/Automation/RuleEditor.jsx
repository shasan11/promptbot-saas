import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Modal from '@/Components/UI/Modal';
import Select from '@/Components/UI/Select';
import Textarea from '@/Components/UI/Textarea';
import { useForm } from '@inertiajs/react';

const fields = ['resource.priority', 'resource.status', 'resource.team_id', 'resource.assignee_id', 'channel.type', 'customer.status', 'customer.language', 'customer.segment', 'time.hour', 'time.weekday'];
const operators = ['equals', 'not_equals', 'in', 'not_in', 'contains', 'greater_than', 'less_than', 'is_null', 'is_not_null'];
const actions = ['set_priority', 'assign_team', 'assign_user', 'set_status', 'add_tag', 'create_task', 'ai_draft_reply'];
const triggers = ['conversation.created', 'conversation.updated', 'message.received', 'message.sent', 'ticket.created', 'ticket.updated', 'scheduled.hourly', 'scheduled.daily'];
const defaultRule = () => ({ field: 'resource.priority', operator: 'equals', value: 'normal' });
const group = (value) => value?.rules ? value : { operator: 'and', rules: Array.isArray(value) ? value : value?.field ? [value] : [] };

function Conditions({ value, onChange, segments, depth = 0 }) {
    const rules = value.rules;
    const replace = (index, rule) => onChange({ ...value, rules: rules.map((current, position) => position === index ? rule : current) });
    const add = (rule) => onChange({ ...value, rules: [...rules, rule] });
    return (
        <fieldset className="space-y-3 rounded-lg border p-3">
            <legend className="px-1 font-medium">{depth ? 'Condition group' : 'Conditions'}</legend>
            <FormField label="Match"><Select value={value.operator} onChange={(event) => onChange({ ...value, operator: event.target.value })}>
                <option value="and">All conditions</option><option value="or">Any condition</option>
            </Select></FormField>
            {rules.map((rule, index) => (
                <div key={index} className="space-y-2 rounded border p-3">
                    {rule.rules ? <Conditions value={group(rule)} onChange={(next) => replace(index, next)} segments={segments} depth={depth + 1} /> : (
                        <div className="grid gap-2 sm:grid-cols-3">
                            <FormField label="Field"><Select value={rule.field} onChange={(event) => replace(index, { field: event.target.value, operator: 'equals', value: '' })}>
                                {fields.map((field) => <option key={field} value={field}>{field === 'customer.segment' ? 'Customer segment' : field}</option>)}
                            </Select></FormField>
                            <FormField label="Operator"><Select value={rule.operator} onChange={(event) => replace(index, { ...rule, operator: event.target.value, value: '' })}>
                                {(rule.field === 'customer.segment' ? operators.slice(0, 2) : operators).map((operator) => <option key={operator} value={operator}>{operator.replaceAll('_', ' ')}</option>)}
                            </Select></FormField>
                            {!['is_null', 'is_not_null'].includes(rule.operator) && <FormField label="Value" hint={['in', 'not_in'].includes(rule.operator) ? 'Separate values with commas.' : undefined}>
                                {rule.field === 'customer.segment'
                                    ? <Select value={rule.value ?? ''} onChange={(event) => replace(index, { ...rule, value: event.target.value })}>
                                        <option value="">Choose a segment</option>
                                        {rule.value && !segments.some((item) => item.public_uuid === rule.value) && <option value={rule.value}>Paused segment</option>}
                                        {segments.map((item) => <option key={item.public_uuid} value={item.public_uuid}>{item.name}</option>)}
                                    </Select>
                                    : <Input value={Array.isArray(rule.value) ? rule.value.join(', ') : (rule.value ?? '')} onChange={(event) => replace(index, { ...rule, value: event.target.value })} />}
                            </FormField>}
                        </div>
                    )}
                    <Button size="sm" variant="ghost" onClick={() => onChange({ ...value, rules: rules.filter((_, position) => position !== index) })}>Remove</Button>
                </div>
            ))}
            <div className="flex flex-wrap gap-2">
                <Button size="sm" variant="secondary" disabled={rules.length >= 20} onClick={() => add(defaultRule())}>Add condition</Button>
                {depth < 3 && <Button size="sm" variant="secondary" disabled={rules.length >= 20} onClick={() => add({ operator: 'and', rules: [defaultRule()] })}>Add group</Button>}
            </div>
        </fieldset>
    );
}

function serialize(conditions) {
    return { ...conditions, rules: conditions.rules.map((rule) => {
        if (rule.rules) return serialize(rule);
        if (!['in', 'not_in'].includes(rule.operator) || Array.isArray(rule.value)) return rule;
        const numeric = ['resource.team_id', 'resource.assignee_id', 'time.hour', 'time.weekday'].includes(rule.field);
        return { ...rule, value: String(rule.value ?? '').split(',').map((value) => value.trim()).filter(Boolean)
            .map((value) => numeric && /^\d+$/.test(value) ? Number(value) : value) };
    }) };
}

export default function RuleEditor({ record, segments, url, close }) {
    const form = useForm({
        name: record.name, description: record.description ?? '', trigger: record.trigger,
        resource_type: record.resource_type, priority: record.priority,
        conditions: group(record.conditions), actions: record.actions ?? [],
    });
    const save = (event) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, conditions: serialize(data.conditions) }))
            .put(url, { preserveScroll: true, onSuccess: close });
    };
    const changeAction = (index, value) => form.setData('actions', form.data.actions.map((action, position) => position === index ? value : action));

    return (
        <Modal open title="Edit automation rule" onClose={close} size="xl">
            <form className="space-y-4" onSubmit={save}>
                {!!Object.keys(form.errors).length && <ul role="alert" className="space-y-1 text-sm text-rose-700">{Object.entries(form.errors).map(([key, error]) => <li key={key}>{error}</li>)}</ul>}
                <FormField label="Name" required><Input required value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} /></FormField>
                <FormField label="Description"><Textarea rows={2} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} /></FormField>
                <div className="grid gap-3 sm:grid-cols-3">
                    <FormField label="Trigger"><Select value={form.data.trigger} onChange={(event) => form.setData('trigger', event.target.value)}>
                        {triggers.map((trigger) => <option key={trigger} value={trigger}>{trigger}</option>)}
                    </Select></FormField>
                    <FormField label="Resource"><Select value={form.data.resource_type} onChange={(event) => form.setData('resource_type', event.target.value)}>
                        <option value="conversation">Conversation</option><option value="ticket">Ticket</option>
                    </Select></FormField>
                    <FormField label="Priority"><Input type="number" min="0" required value={form.data.priority} onChange={(event) => form.setData('priority', event.target.value)} /></FormField>
                </div>
                <Conditions value={form.data.conditions} onChange={(value) => form.setData('conditions', value)} segments={segments} />
                <fieldset className="space-y-3 rounded-lg border p-3">
                    <legend className="px-1 font-medium">Actions</legend>
                    {form.data.actions.map((action, index) => (
                        <div key={index} className="grid items-end gap-2 sm:grid-cols-[1fr_1fr_auto]">
                            <FormField label="Action"><Select value={action.type} onChange={(event) => changeAction(index, { type: event.target.value, value: '' })}>
                                {actions.map((type) => <option key={type} value={type}>{type.replaceAll('_', ' ')}</option>)}
                            </Select></FormField>
                            {action.type !== 'ai_draft_reply' && <FormField label="Value"><Input value={action.value ?? ''} onChange={(event) => changeAction(index, { ...action, value: event.target.value })} /></FormField>}
                            <Button size="sm" variant="ghost" onClick={() => form.setData('actions', form.data.actions.filter((_, position) => index !== position))}>Remove</Button>
                        </div>
                    ))}
                    <Button size="sm" variant="secondary" disabled={form.data.actions.length >= 20} onClick={() => form.setData('actions', [...form.data.actions, { type: 'set_priority', value: 'normal' }])}>Add action</Button>
                </fieldset>
                <div className="flex justify-end gap-2"><Button variant="secondary" onClick={close}>Cancel</Button><Button type="submit" variant="brand" loading={form.processing}>Save rule</Button></div>
            </form>
        </Modal>
    );
}
