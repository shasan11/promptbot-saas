import { Head, Link } from '@inertiajs/react';
export default function HelpCenter({ settings, articles, query, forms }) {
    return (
        <main className="min-h-screen bg-slate-50">
            <Head title={settings.name} />
            <header
                className="px-4 py-14 text-white"
                style={{ backgroundColor: settings.primary_color }}
            >
                <div className="mx-auto max-w-4xl">
                    <h1 className="text-3xl font-bold">{settings.name}</h1>
                    <p className="mt-2 opacity-90">{settings.welcome_text}</p>
                    <form className="mt-6">
                        <input
                            name="q"
                            defaultValue={query}
                            className="w-full rounded-lg border-0 px-4 py-3 text-slate-900 shadow"
                            placeholder="Search help articles"
                        />
                    </form>
                </div>
            </header>
            <section className="mx-auto grid max-w-4xl gap-4 px-4 py-10 md:grid-cols-[1fr,260px]">
                <div className="space-y-3">
                    {articles.data.map((x) => (
                        <details key={x.uuid} className="rounded-lg border bg-white p-4">
                            <summary className="cursor-pointer font-semibold">{x.question}</summary>
                            <div className="mt-3 whitespace-pre-wrap text-sm text-slate-600">
                                {x.answer}
                            </div>
                        </details>
                    ))}
                    {articles.data.length === 0 && (
                        <p className="rounded-lg border bg-white p-8 text-center text-slate-500">
                            No published articles matched your search.
                        </p>
                    )}
                </div>
                <aside className="rounded-lg border bg-white p-4">
                    <h2 className="font-semibold">Contact support</h2>
                    <div className="mt-3 space-y-2">
                        {forms.map((x) => (
                            <Link
                                key={x.slug}
                                className="block rounded border px-3 py-2 text-sm text-brand-700"
                                href={route('tenant.forms.show', x.slug)}
                            >
                                {x.name}
                            </Link>
                        ))}
                    </div>
                </aside>
            </section>
        </main>
    );
}
