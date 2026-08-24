import Modal from '@/Components/UI/Modal';
import { Link } from '@inertiajs/react';
import { FileEdit, FileText, Globe, HelpCircle, PenLine } from 'lucide-react';

const OPTIONS = [
    {
        label: 'Upload files',
        description: 'Policies, manuals, guides and presentations.',
        icon: FileText,
        route: 'tenant.admin.knowledge.documents.index',
        tone: 'bg-blue-50 text-blue-700',
    },
    {
        label: 'Connect a website',
        description: 'Keep answers in sync with your help centre or docs.',
        icon: Globe,
        route: 'tenant.admin.knowledge.websites.index',
        tone: 'bg-violet-50 text-violet-700',
    },
    {
        label: 'Write an answer',
        description: 'Teach the AI a specific customer question and answer.',
        icon: HelpCircle,
        route: 'tenant.admin.knowledge.faqs.index',
        tone: 'bg-emerald-50 text-emerald-700',
    },
    {
        label: 'Create an article',
        description: 'Author a reviewed policy, procedure or how-to.',
        icon: FileEdit,
        route: 'tenant.admin.knowledge.articles.index',
        tone: 'bg-amber-50 text-amber-700',
    },
    {
        label: 'Paste text',
        description: 'Add a short note or instruction directly.',
        icon: PenLine,
        route: 'tenant.admin.knowledge.text-sources.index',
        tone: 'bg-slate-100 text-slate-700',
    },
];

export default function AddKnowledgeDialog({ open, onClose, knowledgeBase }) {
    const context = knowledgeBase ? { knowledge_base: knowledgeBase, add: 1 } : { add: 1 };

    return (
        <Modal
            open={open}
            onClose={onClose}
            title="Add knowledge"
            description="Choose the easiest way to teach your AI something new."
            size="2xl"
        >
            <div className="grid gap-3 sm:grid-cols-2">
                {OPTIONS.map((option) => {
                    const Icon = option.icon;

                    return (
                        <Link
                            key={option.label}
                            href={route(option.route, context)}
                            className="group flex min-h-28 items-start gap-4 rounded-xl border border-slate-200 bg-white p-4 transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-soft-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                        >
                            <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${option.tone}`}>
                                <Icon className="h-5 w-5" aria-hidden="true" />
                            </span>
                            <span>
                                <span className="block text-sm font-semibold text-slate-900 group-hover:text-brand-700">{option.label}</span>
                                <span className="mt-1 block text-xs leading-5 text-slate-500">{option.description}</span>
                            </span>
                        </Link>
                    );
                })}
            </div>
        </Modal>
    );
}
