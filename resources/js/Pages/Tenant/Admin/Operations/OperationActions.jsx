import ModuleActions, { choices } from '@/Components/Tenant/ModuleActions';

const option = (value, label) => ({ value, label });
const priorities = ['low', 'normal', 'high', 'urgent'];
const operators = ['equals', 'not_equals', 'in', 'contains'];
const fields = [
    option('resource.priority', 'Priority'), option('channel.type', 'Channel type'),
    option('customer.language', 'Customer language'), option('customer.status', 'Customer status'),
    option('customer.segment', 'Customer segment'),
];
const name = { name: 'name', label: 'Name', required: true };
const priority = { name: 'priority', label: 'Order priority', type: 'number' };
const description = { name: 'description', label: 'Description', type: 'textarea', rows: 2 };
const condition = (record) => record.conditions?.rules?.[0] ?? {};
const action = (record) => record.actions?.[0] ?? {};
const json = (value) => value == null ? '' : JSON.stringify(value, null, 2);
const targetFields = (targets) => priorities.filter((level) => targets?.[level]).flatMap((level) =>
    [['first_response', 'first response'], ['next_response', 'next response'], ['resolution', 'resolution']].map(([key, label]) => ({
        name: `targets.${level}.${key}`, label: `${level[0].toUpperCase() + level.slice(1)} priority ${label} (minutes)`,
        type: 'number', min: 1, required: key !== 'next_response',
    })));

function actionFields(sets) {
    return [
        { name: 'action_type', label: 'Action', options: Object.keys(sets).map((type) => option(type, type.replaceAll('_', ' '))) },
        { name: 'action_value', label: 'Action value', options: (data) => [option('', 'Choose a value'), ...(sets[data.action_type] ?? [])] },
    ];
}

export default function OperationActions({ record, kind, teams = [], users = [], queues = [], policies = [], businessHours = [], segments = [] }) {
    const destinations = (items) => items.filter((item) => item.active && item.public_uuid !== record.public_uuid);
    const base = 'tenant.admin.operations';
    const { public_uuid, ...values } = record;
    const simpleAction = action(record);
    const simpleCondition = condition(record);
    const actionValue = simpleAction.team_id ?? simpleAction.user_id ?? simpleAction.queue_id ?? simpleAction.priority ?? '';
    const commonActions = { assign_team: choices(teams), assign_user: choices(users), set_priority: priorities };

    const config = {
        queues: {
            label: 'queue',
            destinations: destinations(queues),
            initial: {
                name: values.name, description: values.description, team_id: values.team_id, priority: values.priority,
                assignment_method: values.assignment_method, capacity: values.capacity, channel_scope: json(values.channel_scope), conditions: json(values.conditions),
            },
            fields: [name, description, { name: 'team_id', label: 'Team', options: choices(teams, 'No team') }, priority,
                { name: 'assignment_method', label: 'Assignment', options: [option('manual', 'Manual'), option('round_robin', 'Round robin'), option('load_based', 'Load based')] },
                { name: 'capacity', label: 'Capacity', type: 'number' }, { name: 'channel_scope', label: 'Channel IDs', type: 'json', rows: 2 },
                { name: 'conditions', label: 'Routing conditions', type: 'json' }],
        },
        rules: {
            label: 'routing rule',
            initial: {
                name: values.name, resource_type: values.resource_type, priority: values.priority, field: simpleCondition.field ?? 'resource.priority',
                operator: simpleCondition.operator ?? 'equals', value: simpleCondition.value ?? '',
                action_type: simpleAction.type ?? 'assign_team', action_value: actionValue,
            },
            fields: [name, { name: 'resource_type', label: 'Resource', options: ['conversation', 'ticket'] }, priority,
                { name: 'field', label: 'Condition field', options: fields.some((field) => field.value === simpleCondition.field) || !simpleCondition.field
                    ? fields : [...fields, option(simpleCondition.field, simpleCondition.field)] },
                { name: 'operator', label: 'Operator', options: (data) => data.field === 'customer.segment' ? operators.slice(0, 2) : operators },
                { name: 'value', label: 'Value', options: (data) => data.field === 'customer.segment'
                    ? [option('', 'Choose a segment'), ...segments.map((segment) => option(segment.public_uuid, segment.name))] : null },
                ...actionFields({ ...commonActions, assign_queue: choices(queues) })],
        },
        sla: {
            label: 'SLA policy',
            destinations: destinations(policies),
            initial: {
                name: values.name, description: values.description, priority: values.priority, calendar_mode: values.calendar_mode,
                business_hours_policy_id: values.business_hours_policy_id, approaching_percentage: values.approaching_percentage,
                targets: values.targets ?? {}, pause_statuses: json(values.pause_statuses),
            },
            fields: [name, description, priority, { name: 'calendar_mode', label: 'Calendar', options: [option('business_hours', 'Business hours'), option('24_7', '24/7')] },
                { name: 'business_hours_policy_id', label: 'Business hours policy', options: choices(businessHours, 'Default / 24/7') },
                { name: 'approaching_percentage', label: 'Approaching at (%)', type: 'number', min: 1, max: 99 },
                ...targetFields(values.targets),
                { name: 'pause_statuses', label: 'Statuses that pause the SLA', type: 'json', rows: 2 }],
        },
        escalations: {
            label: 'escalation rule',
            initial: {
                name: values.name, priority: values.priority, sla_state: simpleCondition.value ?? 'breached',
                action_type: simpleAction.type ?? 'set_priority', action_value: actionValue, cooldown_minutes: values.cooldown_minutes,
            },
            fields: [name, priority, { name: 'sla_state', label: 'SLA state', options: ['approaching', 'breached'] },
                ...actionFields({ ...commonActions, notify_user: choices(users) }),
                { name: 'cooldown_minutes', label: 'Cooldown (minutes)', type: 'number' }],
        },
    }[kind];

    return <ModuleActions record={{ ...record, public_uuid }} label={config.label} routeBase={`${base}.${kind}`}
        destinations={config.destinations} edit={{ initial: config.initial, fields: config.fields }} />;
}
