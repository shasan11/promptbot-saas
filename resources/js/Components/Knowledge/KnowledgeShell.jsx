import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageLoading from '@/Components/UI/PageLoading';

/**
 * Knowledge is a focused workflow inside the main application. The global
 * sidebar is the one source of navigation. Keeping this shell content-only
 * avoids a second menu competing with the app's main navigation.
 */
export default function KnowledgeShell({ title, description, actions, toolbar, children }) {
    return (
        <AuthenticatedLayout title={title || 'Knowledge'}>
            <PageLoading>
                <div className="min-w-0">
                    {(title || description || actions) && (
                        <header className="mb-6 flex flex-col gap-4 border-b border-slate-200/80 pb-5 sm:flex-row sm:items-end sm:justify-between">
                            <div className="min-w-0">
                                <p className="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Knowledge</p>
                                {title && <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">{title}</h1>}
                                {description && <p className="mt-2 max-w-3xl text-sm leading-6 text-slate-500">{description}</p>}
                            </div>
                            {actions && <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:shrink-0 [&>*]:w-full sm:[&>*]:w-auto">{actions}</div>}
                        </header>
                    )}
                    {toolbar}
                    {children}
                </div>
            </PageLoading>
        </AuthenticatedLayout>
    );
}
