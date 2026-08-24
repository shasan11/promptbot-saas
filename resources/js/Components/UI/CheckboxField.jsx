import { useId } from 'react';

/**
 * A checkbox with its label, hint and hit area.
 *
 * Bare `<input type="checkbox">` next to a `<span>` was the pattern across the
 * app, which produced two defects everywhere it appeared: the label was not
 * associated with the control (screen readers announced the sign-in page's
 * "Remember me" as "on"), and the tap target was the 16px box itself — below
 * both the WCAG 2.2 minimum of 24px and the 44px platform guidance, on a tool
 * support agents use from phones.
 *
 * Wrapping the input inside its own `<label>` fixes both at once: the
 * association becomes implicit, and the entire padded row becomes the target.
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
            <input
                id={id}
                name={name}
                type="checkbox"
                checked={Boolean(checked)}
                disabled={disabled}
                aria-describedby={hintId}
                onChange={(event) => onChange?.(event.target.checked, event)}
                // mt-0.5 aligns the box with the first line of the label rather
                // than the centre of a two-line block.
                className="mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
            />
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
