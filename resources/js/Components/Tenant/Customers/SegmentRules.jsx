import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Input from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';

const fields = {
    status: 'Status', preferred_language: 'Preferred language', country: 'Country',
    company_id: 'Company', tag: 'Tag', custom_field: 'Custom field',
};
const operators = { equals: 'Is', not_equals: 'Is not', contains: 'Contains' };

export const newRule = () => ({ field: 'status', operator: 'equals', value: 'active' });
export const newGroup = () => ({ operator: 'and', rules: [newRule()] });

export function normalizeRules(conditions) {
    if (conditions?.rules) return { ...conditions, rules: conditions.rules.map((rule) => rule.rules ? normalizeRules(rule) : { ...rule, value: String(rule.value ?? '') }) };
    if (conditions?.field) return { operator: 'and', rules: [{ ...conditions, value: String(conditions.value ?? '') }] };
    if (Array.isArray(conditions)) return normalizeRules({ operator: 'and', rules: conditions });
    return newGroup();
}

function Rule({ rule, onChange, options }) {
    const choices = rule.field === 'company_id' && rule.operator !== 'contains' ? options.companies
        : rule.field === 'tag' && rule.operator !== 'contains' ? options.tags
        : rule.field === 'status' && rule.operator !== 'contains' ? ['active', 'inactive', 'blocked', 'vip'].map((status) => ({ public_uuid: status, name: status }))
        : null;

    return (
        <div className="grid flex-1 gap-2 sm:grid-cols-3">
            <FormField label="Contact field">
                <Select value={rule.field} onChange={(event) => onChange({ field: event.target.value, operator: 'equals', value: '', key: '' })}>
                    {Object.entries(fields).map(([value, label]) => <option value={value} key={value}>{label}</option>)}
                </Select>
            </FormField>
            <FormField label="Operator">
                <Select value={rule.operator} onChange={(event) => onChange({ ...rule, operator: event.target.value })}>
                    {Object.entries(operators).map(([value, label]) => <option value={value} key={value}>{label}</option>)}
                </Select>
            </FormField>
            <FormField label="Value">
                {choices ? (
                    <Select value={rule.value} onChange={(event) => onChange({ ...rule, value: event.target.value })}>
                        <option value="">Select {fields[rule.field].toLowerCase()}</option>
                        {rule.value && !choices.some((item) => item.public_uuid === rule.value) && <option value={rule.value}>{rule.value}</option>}
                        {choices.map((item) => <option key={item.public_uuid} value={item.public_uuid}>{item.name}</option>)}
                    </Select>
                ) : <Input value={rule.value} onChange={(event) => onChange({ ...rule, value: event.target.value })} />}
            </FormField>
            {rule.field === 'custom_field' && (
                <FormField label="Custom field">
                    <Select value={rule.key ?? ''} onChange={(event) => onChange({ ...rule, key: event.target.value })}>
                        <option value="">Select a field</option>
                        {rule.key && !options.customFields?.some((item) => item.key === rule.key) && <option value={rule.key}>{rule.key}</option>}
                        {options.customFields?.map((item) => <option key={item.key} value={item.key}>{item.label}</option>)}
                    </Select>
                </FormField>
            )}
        </div>
    );
}

export default function SegmentRules({ group, onChange, options, errors = {}, path = 'conditions', depth = 0 }) {
    const updateRules = (rules) => onChange({ ...group, rules });
    return (
        <fieldset className="space-y-3 rounded-lg border border-slate-200 p-3">
            <legend className="px-1 text-sm font-semibold">{depth ? 'Rule group' : 'Segment rules'}</legend>
            <FormField label="Match">
                <Select value={group.operator} className="max-w-48" onChange={(event) => onChange({ ...group, operator: event.target.value })}>
                    <option value="and">All rules</option>
                    <option value="or">Any rule</option>
                </Select>
            </FormField>
            {errors[path] && <p className="text-sm text-red-600">{errors[path]}</p>}
            {group.rules.map((rule, index) => {
                const update = (value) => updateRules(group.rules.map((item, position) => index === position ? value : item));
                const rulePath = `${path}.rules.${index}`;
                return (
                    <div className="space-y-1" key={index}>
                        <div className="flex flex-wrap items-end gap-2">
                            {rule.rules ? <div className="w-full"><SegmentRules group={rule} onChange={update} options={options} path={rulePath} errors={errors} depth={depth + 1} /></div>
                                : <Rule rule={rule} onChange={update} options={options} />}
                            <Button size="sm" variant="secondary" disabled={group.rules.length === 1} onClick={() => updateRules(group.rules.filter((_, position) => position !== index))}>Remove {rule.rules ? 'group' : 'rule'}</Button>
                        </div>
                        {!rule.rules && errors[rulePath] && <p className="text-sm text-red-600">{errors[rulePath]}</p>}
                    </div>
                );
            })}
            <div className="flex flex-wrap gap-2">
                <Button size="sm" variant="secondary" disabled={group.rules.length >= 20} onClick={() => updateRules([...group.rules, newRule()])}>Add rule</Button>
                {depth < 3 && <Button size="sm" variant="secondary" disabled={group.rules.length >= 20} onClick={() => updateRules([...group.rules, newGroup()])}>Add rule group</Button>}
            </div>
        </fieldset>
    );
}
