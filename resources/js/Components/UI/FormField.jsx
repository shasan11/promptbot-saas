import { Children, cloneElement, isValidElement, useId } from 'react';

/** Native elements a `<label for>` can legally point at. */
const LABELABLE = ['input', 'select', 'textarea', 'button', 'meter', 'output', 'progress'];

/**
 * Whether this child is a control that can carry the field's id and ARIA.
 *
 * Checked explicitly rather than inferred, because the alternative — cloning
 * whatever single child turns up — would put `id` and `aria-invalid` on layout
 * wrappers like the chip and example editors, where a `<label for>` pointing at
 * a `<div>` does nothing and the ARIA is just noise. Design-system primitives
 * opt in by setting `isFormControl`.
 */
function isFormControl(child) {
    return typeof child.type === 'string'
        ? LABELABLE.includes(child.type)
        : Boolean(child.type?.isFormControl);
}

/**
 * A labelled form control.
 *
 * The association between the label, its control, the hint and the error is
 * made here rather than being left to each call site. It used to render
 * `<label htmlFor={id}>` and do nothing with that id, so a field was only
 * correctly labelled if the page happened to pass the same `id` twice — to
 * this component *and* to the input inside it. Two thirds of the 333 fields in
 * the app did not, which meant an unclickable label and a control with no
 * accessible name.
 *
 * Wiring it here makes the correct behaviour the default and the only option:
 * a generated id is injected into the child, along with `aria-invalid` and an
 * `aria-describedby` pointing at whichever of the hint or error is showing.
 * Call sites can still pass an explicit `id` when something external needs to
 * reference the control (a `scrollIntoView` target, a test hook), and it wins.
 *
 * Only a single element child is enhanced. A field wrapping several controls —
 * a radio group, a chip editor — labels itself as a group instead, which is
 * the correct markup for that case anyway.
 */
export default function FormField({
    id,
    label,
    hint,
    error,
    required = false,
    optional = false,
    children,
    className = '',
}) {
    const generatedId = useId();
    const fieldId = id || `field-${generatedId}`;
    const hintId = `${fieldId}-hint`;
    const errorId = `${fieldId}-error`;

    // The error replaces the hint visually, so only the visible one is
    // announced — describing a field by text that is not on screen is worse
    // than describing it by nothing.
    const describedBy = error ? errorId : hint ? hintId : undefined;

    const child = Children.count(children) === 1 ? Children.only(children) : null;
    const enhanceable = isValidElement(child) && isFormControl(child);

    const control = enhanceable
        ? cloneElement(child, {
            // An explicit id on the child still wins: some controls are
            // referenced by id from elsewhere in the page.
            id: child.props.id || fieldId,
            'aria-invalid': child.props['aria-invalid'] ?? (error ? true : undefined),
            'aria-describedby': child.props['aria-describedby'] || describedBy,
            'aria-required': child.props['aria-required'] ?? (required || undefined),
        })
        : children;

    // A field containing several controls — or one control nested inside a
    // layout wrapper — is labelled as a group, so the label still applies to
    // all of them rather than silently to none.
    //
    // The exception is an explicit `id`: passing one is the call site asserting
    // that a control with that id exists somewhere in the subtree, which is how
    // fields with a decorated control (a password field with a show/hide
    // button, an input with an inline prefix) stay correctly labelled. Ignoring
    // it here would silently *remove* an association those fields already had.
    const isGroup = !enhanceable && !id;

    return (
        <div
            className={className}
            role={isGroup && label ? 'group' : undefined}
            aria-labelledby={isGroup && label ? `${fieldId}-label` : undefined}
        >
            {label && (
                <label
                    id={`${fieldId}-label`}
                    htmlFor={isGroup ? undefined : fieldId}
                    className="flex items-baseline justify-between text-sm font-medium text-slate-700"
                >
                    <span>
                        {label}
                        {required && (
                            <span className="ml-0.5 text-rose-600" aria-hidden="true">*</span>
                        )}
                        {required && <span className="sr-only"> (required)</span>}
                    </span>
                    {optional && <span className="text-xs font-normal text-slate-400">Optional</span>}
                </label>
            )}

            <div className={label ? 'mt-1.5' : ''}>{control}</div>

            {hint && !error && (
                <p id={hintId} className="mt-1.5 text-xs text-slate-500">
                    {hint}
                </p>
            )}

            {error && (
                <p id={errorId} className="mt-1.5 text-xs font-medium text-rose-600" role="alert">
                    {error}
                </p>
            )}
        </div>
    );
}
