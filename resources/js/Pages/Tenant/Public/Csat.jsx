import Button from '@/Components/UI/Button';
import FormField from '@/Components/UI/FormField';
import Textarea from '@/Components/UI/Textarea';
import { Head, useForm, usePage } from '@inertiajs/react';

export default function Csat({ question, scale, answered, submitUrl }) {
    const form = useForm({ rating: '', comment: '' });
    const status = usePage().props.flash?.status;

    return (
        <main className="min-h-screen bg-slate-50 px-4 py-12">
            <Head title="Rate your support experience" />
            <section className="mx-auto max-w-xl space-y-5 rounded-xl border bg-white p-6 shadow-sm">
                <h1 className="text-2xl font-bold">{question}</h1>
                {answered ? <p role="status">{status || "Thanks, you've already answered"}</p> : (
                    <form className="space-y-5" onSubmit={(event) => { event.preventDefault(); form.post(submitUrl); }}>
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">Rating from 1 to {scale}</legend>
                            <div className="flex flex-wrap gap-2">
                                {Array.from({ length: scale }, (_, index) => index + 1).map((rating) => (
                                    <label key={rating} className="cursor-pointer rounded-md border px-3 py-2 has-[:checked]:border-violet-600 has-[:checked]:bg-violet-50">
                                        <input type="radio" name="rating" value={rating} checked={form.data.rating === rating} onChange={() => form.setData('rating', rating)} required className="mr-1" />
                                        {rating}
                                    </label>
                                ))}
                            </div>
                            {form.errors.rating && <p className="text-sm text-red-600">{form.errors.rating}</p>}
                        </fieldset>
                        <FormField label="Comment" error={form.errors.comment}>
                            <Textarea value={form.data.comment} onChange={(event) => form.setData('comment', event.target.value)} maxLength={5000} />
                        </FormField>
                        <Button type="submit" variant="brand" disabled={form.processing}>Submit feedback</Button>
                    </form>
                )}
            </section>
        </main>
    );
}
