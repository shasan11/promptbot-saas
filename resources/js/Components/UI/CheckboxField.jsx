import { Check } from 'lucide-react';
import { useId } from 'react';

/**
 * A checkbox with its label, hint and hit area.
 *
 * Bare `<input type="checkbox">` next to a `<span>` was the pattern across the
 * app, which produced three defects everywhere it appeared: the label was not
 * associated with the control (screen readers announced the sign-in page's
 * "Remember me" as "on"), the tap target was the 16px box itself — below both
 * the WCAG 2.2 minimum of 24px and the 44px platform guidance, and the box
 * itself was the browser's native checkbox — a different shape and checkmark
 * on every OS/browser, tinted rather than actually styled.
 *
 * Wrapping the input inside its own `<label>` fixes the first two; drawing the
 * box in Tailwind fixes the third. The real `<input>` stays for keyboard,
 * screen-reader and form semantics — `appearance-none` just strips its native
 * paint, and a `Check` icon layered on top stands in for the native glyph.
 */
export default function CheckboxField({
    checked,
    onChange,
    label,
    hint,
    disabled = false,
    name,
    className = '',
}) {
    const id = useId();
    const hintId = hint ? `${id}-hint` : undefined;

    return (
        <label
            htmlFor={id}
            className={`flex cursor-pointer items-start gap-2.5 rounded-lg p-3 transition hover:bg-slate-50 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60 ${className}`}
        >
            {/* mt-0.5 aligns the box with the first line of the label rather
                than the centre of a two-line block. */}
            <span className="relative mt-0.5 flex h-4 w-4 shrink-0">
                <input
                    id={id}
                    name={name}
                    type="checkbox"
                    checked={Boolean(checked)}
                    disabled={disabled}
                    aria-describedby={hintId}
                    onChange={(event) => onChange?.(event.target.checked, event)}
                    className="peer h-4 w-4 shrink-0 cursor-pointer appearance-none rounded border border-slate-300 bg-white transition checked:border-brand-600 checked:bg-brand-600 hover:border-slate-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1 disabled:cursor-not-allowed"
                />
                <Check
                    className="pointer-events-none absolute inset-0 h-4 w-4 scale-75 text-white opacity-0 transition peer-checked:scale-100 peer-checked:opacity-100"
                    strokeWidth={3}
                    aria-hidden="true"
                />
            </span>
            <span className="min-w-0">
                <span className="block text-sm font-medium text-slate-700">{label}</span>
                {hint && (
                    <span id={hintId} className="mt-0.5 block text-[11px] leading-4 text-slate-500">
                        {hint}
                    </span>
                )}
            </span>
        </label>
    );
}
