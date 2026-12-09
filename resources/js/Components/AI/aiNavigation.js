import { Activity, BarChart3, Bot, Braces, CheckSquare2, ClipboardCheck, Cpu, FlaskConical, Gauge, Settings, Wrench } from 'lucide-react';

const a = (name) => `tenant.admin.ai.${name}`;

/**
 * The one map of AI replies: its tabs, the pages inside each tab, and the
 * directory on its Overview all read from here.
 */
export const AI_OVERVIEW = { route: a('index'), permission: 'ai.view' };

export const AI_SECTIONS = [
    {
        label: 'Agents & prompts',
        icon: Bot,
        description: 'The agents that draft replies, and the prompt templates they use.',
        items: [
            { label: 'Agents', route: a('agents.index'), pattern: a('agents.*'), icon: Bot, permission: 'ai.agents.view', description: 'Create agents and deploy reviewed versions.' },
            { label: 'Prompts', route: a('prompts.index'), pattern: a('prompts.*'), icon: Braces, permission: 'ai.prompts.view', description: 'Reusable, versioned prompt templates.' },
        ],
    },
    {
        label: 'Testing',
        icon: FlaskConical,
        description: 'Check answers before customers see them.',
        items: [
            { label: 'Playground', route: a('playground.index'), pattern: a('playground.*'), icon: FlaskConical, permission: 'ai.playground.use', description: 'Chat with a real agent and watch its reply.' },
            { label: 'Evaluations', route: a('evaluations.index'), pattern: a('evaluations.*'), icon: ClipboardCheck, permission: 'ai.evaluations.view', description: 'Repeatable suites for grounding, safety, quality and latency.' },
        ],
    },
    {
        label: 'Approvals',
        icon: CheckSquare2,
        description: 'Risky AI actions waiting for a person to approve them.',
        items: [
            { label: 'Approvals', route: a('approvals.index'), pattern: a('approvals.*'), icon: CheckSquare2, permission: 'ai.approvals.view', description: 'Approve or reject risk-gated AI tool actions.' },
        ],
    },
    {
        label: 'Monitoring',
        icon: Gauge,
        description: 'What the AI did and what it cost.',
        items: [
            { label: 'Usage', route: a('usage.index'), pattern: a('usage.*'), icon: BarChart3, permission: 'ai.usage.view', description: 'Token usage and cost for the last 30 days.' },
            { label: 'Logs', route: a('logs.index'), pattern: a('logs.*'), icon: Activity, permission: 'ai.logs.view', description: 'Every AI run, with any errors.' },
        ],
    },
    {
        label: 'Setup',
        icon: Wrench,
        description: 'Model providers, and safety, cost and retention controls.',
        items: [
            { label: 'Providers', route: a('providers.index'), pattern: a('providers.*'), icon: Cpu, permission: 'ai.providers.view', description: 'Connect your own model providers.' },
            { label: 'AI settings', route: a('settings.edit'), pattern: a('settings.*'), icon: Settings, permission: 'ai.settings.manage', description: 'Safety, cost and retention controls for the workspace.' },
        ],
    },
];
