import Button from '@/Components/UI/Button';
import { X } from 'lucide-react';

/**
 * The bar that appears once rows are selected.
 *
 * Fixed to the bottom of the viewport rather than sitting above the list: on a
 * long list the selection that matters is usually the one you have just
 * scrolled to, and a bar pinned to the top would be off-screen exactly when it
 * is needed. It also means adding selection to a list never reflows the list
 * itself.
 *
 * Always states the count in words the user can check against what they see —
 * a bulk action that silently applies to more rows than expected is the single
 * worst thing this pattern can do.
 */
export default function BulkActionBar({ count, onClear, children, noun = 'item' }) {
    if (!count) return null;

    return (
        <div
            role="region"
            aria-label="Bulk actions"
            className="pointer-events-none fixed inset-x-0 bottom-0 z-40 flex justify-center p-4"
        >
            <div className="pointer-events-auto flex w-full max-w-3xl flex-wrap items-center gap-3 rounded-xl border border-slate-700 bg-navy-900 px-4 py-3 text-white shadow-lg">
                <p aria-live="polite" className="text-sm font-semibold">
                    {count} {noun}{count === 1 ? '' : 's'} selected
                </p>

                <div className="flex flex-1 flex-wrap items-center justify-end gap-2">
                    {children}

                    <Button
                        size="sm"
                        variant="ghost"
                        icon={X}
                        onClick={onClear}
                        className="text-slate-300 hover:bg-white/10 hover:text-white"
                    >
                        Clear
                    </Button>
                </div>
            </div>
        </div>
    );
}
