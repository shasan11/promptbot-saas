import { useState } from 'react';

/*
 * Pieces shared by DatePicker and TimePicker, which both replace a native
 * input with a button that opens a Tailwind-styled panel.
 */

/** The trigger matches Input: same border, height, focus ring and error state. */
export const triggerClass = (error) =>
    `flex w-full items-center gap-2 rounded-md border bg-white px-3 py-2 text-left text-base leading-6 shadow-soft transition focus:outline-none focus:ring-2 focus:ring-offset-0 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400 sm:text-sm sm:leading-5 ${
        error
            ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500'
            : 'border-slate-300 focus:border-navy-800 focus:ring-navy-800 data-[open]:border-navy-800 data-[open]:ring-2 data-[open]:ring-navy-800'
    }`;

export const panelClass =
    'z-[70] rounded-lg border border-slate-200 bg-white p-3 shadow-soft-lg transition duration-100 ease-out focus:outline-none data-[closed]:scale-95 data-[closed]:opacity-0';

/** Full width like Input, unless the caller sets a width of its own. */
export const wrapperClass = (className) => `relative block ${/(^|\s)w-/.test(className) ? '' : 'w-full'} ${className}`;

export const pad = (n) => String(n).padStart(2, '0');

/** Formats `HH:mm` in the user's locale, e.g. "2:30 PM" or "14:30". */
export function formatTime(time) {
    const match = /^(\d{1,2}):(\d{2})/.exec(time || '');
    if (!match) return '';
    return new Date(2000, 0, 1, Number(match[1]), Number(match[2])).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
}

export function assignRef(ref, node) {
    if (typeof ref === 'function') ref(node);
    else if (ref) ref.current = node;
}

/**
 * Controlled / uncontrolled value handling with a native-shaped change event,
 * so `onChange={(e) => setData('x', e.target.value)}` keeps working.
 */
export function useFieldValue({ value, defaultValue, onChange, name, type }) {
    const isControlled = value !== undefined;
    const [uncontrolled, setUncontrolled] = useState(defaultValue ?? '');
    const current = String((isControlled ? value : uncontrolled) ?? '');

    const emit = (next) => {
        if (!isControlled) setUncontrolled(next);
        const target = { value: next, name, type };
        onChange?.({ target, currentTarget: target });
    };

    return [current, emit];
}

/**
 * Carries the value into native form submission (FormData) and `required`
 * validation, which a button cannot take part in.
 */
export function FormValueInput({ name, value, required, disabled, buttonRef }) {
    if (!name && !required) return null;
    return (
        <input
            type="text"
            name={name}
            value={value}
            required={required}
            disabled={disabled}
            onChange={() => {}}
            onFocus={() => buttonRef.current?.focus()}
            tabIndex={-1}
            aria-hidden="true"
            className="pointer-events-none absolute inset-0 h-full w-full opacity-0"
        />
    );
}
