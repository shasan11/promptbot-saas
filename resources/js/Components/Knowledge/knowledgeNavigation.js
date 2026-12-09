import {
    AlertTriangle, BarChart3, BookOpen, Database, FileText, FlaskConical, FolderTree, Globe2,
    HelpCircle, Library, Loader, Settings, Type,
} from 'lucide-react';

const k = (name) => `tenant.admin.knowledge.${name}`;

/**
 * The one map of Knowledge: its tabs, the pages inside each tab, and the
 * directory on its Overview all read from here.
 */
export const KNOWLEDGE_OVERVIEW = { route: k('index'), permission: 'knowledge.view' };

export const KNOWLEDGE_SECTIONS = [
    {
        label: 'Knowledge bases',
        icon: Library,
        description: 'The libraries your AI answers from, and how they are organised.',
        items: [
            { label: 'Knowledge bases', route: k('bases.index'), pattern: k('bases.*'), icon: Library, permission: 'knowledge.view', description: 'Containers of related information, each with its own retrieval and access rules.' },
            { label: 'Collections', route: k('collections.index'), pattern: k('collections.*'), icon: FolderTree, permission: 'knowledge.view', description: 'Optional groups inside a knowledge base; access cascades to what is inside.' },
        ],
    },
    {
        label: 'Content',
        icon: Database,
        description: 'Everything your AI has learned from: files, websites, FAQs and articles.',
        items: [
            { label: 'All sources', route: k('sources.index'), pattern: k('sources.*'), icon: Database, permission: 'knowledge.sources.view', description: 'Every source in one list, with its status.' },
            { label: 'Documents', route: k('documents.index'), pattern: k('documents.*'), icon: FileText, permission: 'knowledge.sources.view', description: 'Uploaded files such as PDFs and Word documents.' },
            { label: 'Websites', route: k('websites.index'), pattern: k('websites.*'), icon: Globe2, permission: 'knowledge.sources.view', description: 'Web pages crawled and kept up to date.' },
            { label: 'FAQs', route: k('faqs.index'), pattern: k('faqs.*'), icon: HelpCircle, permission: 'knowledge.sources.view', description: 'Question-and-answer pairs written by your team.' },
            { label: 'Articles', route: k('articles.index'), pattern: k('articles.*'), icon: BookOpen, permission: 'knowledge.sources.view', description: 'Long-form help articles, with a review queue.' },
            { label: 'Text sources', route: k('text-sources.index'), pattern: k('text-sources.*'), icon: Type, permission: 'knowledge.sources.view', description: 'Policies, notes and instructions written directly here.' },
        ],
    },
    {
        label: 'Test knowledge',
        icon: FlaskConical,
        description: 'Ask a question and see which sources would answer it.',
        items: [
            { label: 'Test knowledge', route: k('playground.index'), pattern: k('playground.*'), icon: FlaskConical, permission: 'knowledge.retrieval.test', description: 'Try questions before customers ask them.' },
        ],
    },
    {
        label: 'Insights',
        icon: BarChart3,
        description: 'How well your knowledge answers, and what is still processing.',
        items: [
            { label: 'Analytics', route: k('analytics.index'), pattern: k('analytics.*'), icon: BarChart3, permission: 'knowledge.analytics.view', description: 'How agents use this knowledge, and where it falls short.' },
            { label: 'Processing', route: k('processing.index'), pattern: k('processing.*'), icon: Loader, permission: 'knowledge.sources.view', description: 'Items being prepared in the background.' },
            { label: 'Failed items', route: k('failed.index'), pattern: k('failed.*'), icon: AlertTriangle, permission: 'knowledge.sources.view', description: 'Content that could not be processed, and what to do about it.' },
        ],
    },
    {
        label: 'Settings',
        icon: Settings,
        description: 'Defaults for chunking, crawling and embeddings.',
        items: [
            { label: 'Knowledge settings', route: k('settings.edit'), pattern: k('settings.*'), icon: Settings, permission: 'knowledge.settings.manage', description: 'How sources are split, crawled and indexed.' },
        ],
    },
];
