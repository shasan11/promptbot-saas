import { CornerDownLeft, Search, X } from 'lucide-react';

/**
 * The search field used across list screens.
 *
 * It sits inside a `<form>` and only applies on submit, but nothing said so:
 * a rounded field with a magnifier icon and no submit control promises
 * as-you-type filtering, so people typed, saw nothing change, and concluded
 * search was broken.
 *
 * Rather than debouncing — which would fire a request per pause on every list
 * in the app — the Enter affordance is made visible. A small hint appears once
 * there is text to submit, and disappears again when the field is cleared.
 */
export default function SearchInput({ value, onChange, onClear, placeholder = 'Search…', className = '' }) {
    const hasValue = Boolean(value);

    return (
        <div className={`relative ${className}`}>
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
            <input
                type="search"
                value={value}
                onChange={(event) => onChange?.(event.target.value)}
                placeholder={placeholder}
                aria-label={placeholder}
                aria-describedby={hasValue ? 'search-hint' : undefined}
                // Right padding leaves room for the hint and the clear button
                // so long queries never run underneath them. The native
                // [type=search] cancel icon is suppressed — it would otherwise
                // sit right next to this component's own clear button.
                className={`block h-10 w-full rounded-md border border-slate-300 pl-9 text-sm shadow-soft placeholder:text-slate-400 focus:border-navy-800 focus:outline-none focus:ring-2 focus:ring-navy-800 [&::-webkit-search-cancel-button]:appearance-none ${hasValue ? 'pr-[5.5rem]' : 'pr-9'}`}
            />

            {hasValue && (
                <>
                    <span
                        id="search-hint"
                        className="pointer-events-none absolute right-9 top-1/2 hidden -translate-y-1/2 items-center gap-1 rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-semibold text-slate-500 sm:flex"
                    >
                        <CornerDownLeft className="h-3 w-3" aria-hidden="true" />
                        Enter
                    </span>
                    <button
                        type="button"
                        onClick={onClear}
                        aria-label="Clear search"
                        className="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                    >
                        <X className="h-3.5 w-3.5" />
                    </button>
                </>
            )}
        </div>
    );
}
