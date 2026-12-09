import { Popover, PopoverButton, PopoverPanel } from '@headlessui/react';
import { Clock } from 'lucide-react';
import { forwardRef, useEffect, useRef } from 'react';
import { assignRef, formatTime, FormValueInput, pad, panelClass, triggerClass, useFieldValue, wrapperClass } from './pickerParts';

/*
 * A Tailwind-styled replacement for `<input type="time">`, with the same
 * contract as the native input: the value is an `HH:mm` string and `onChange`
 * receives an event-shaped object with `target.value`.
 * `<Input type="time">` routes here automatically.
 */

/** The hour a time gets when a minute is picked before any hour. */
const DEFAULT_HOUR = 9;

function parseTime(value) {
    const match = /^(\d{1,2}):(\d{2})/.exec(value || '');
    return match ? [Number(match[1]), Number(match[2])] : [null, null];
}

/** Hour labels follow the locale: "9 AM" in en-US, "09" in en-GB. */
const hourLabel = (h) => new Date(2000, 0, 1, h).toLocaleTimeString(undefined, { hour: 'numeric' });

/**
 * Hour and minute columns. Used on its own by TimePicker, and beside the
 * calendar by DatePicker for `datetime-local`.
 */
export function TimeColumns({ value, onChange, minuteStep = 5, min, max, focusOnOpen = false, onMinutePicked, heightClass = 'h-56' }) {
    const [hour, minute] = parseTime(value);
    const hoursRef = useRef(null);
    const minutesRef = useRef(null);

    const step = Math.min(Math.max(1, Math.round(minuteStep)), 60);
    const minutes = Array.from({ length: Math.ceil(60 / step) }, (_, i) => i * step);
    // A value off the step (09:07 with 5-minute steps) must still show as selected.
    if (minute !== null && !minutes.includes(minute)) {
        minutes.push(minute);
        minutes.sort((a, b) => a - b);
    }

    const outOfRange = (time) => (min && time < min) || (max && time > max);
    const hourDisabled = (h) => (max && `${pad(h)}:00` > max) || (min && `${pad(h)}:59` < min);
    const minuteDisabled = (m) => hour !== null && outOfRange(`${pad(hour)}:${pad(m)}`);

    // Centre the selected options in their columns when the panel opens.
    // scrollTop rather than scrollIntoView, which would also scroll the page.
    useEffect(() => {
        for (const column of [hoursRef.current, minutesRef.current]) {
            const selected = column?.querySelector('[aria-pressed="true"]');
            if (selected) column.scrollTop = selected.offsetTop - column.clientHeight / 2 + selected.clientHeight / 2;
        }
        if (focusOnOpen) {
            const target = hoursRef.current?.querySelector('[aria-pressed="true"]') || hoursRef.current?.querySelector('button:not(:disabled)');
            target?.focus();
        }
        // Only on open: re-centring on every pick would jump under the pointer.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const onKeyDown = (event) => {
        const buttons = [...event.currentTarget.parentElement.querySelectorAll('button:not(:disabled)')];
        const index = buttons.indexOf(event.currentTarget);
        const next = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: buttons.length - 1 }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        buttons[Math.min(Math.max(next, 0), buttons.length - 1)]?.focus();
    };

    const option = (selected) =>
        `flex w-full items-center justify-center rounded-md px-2 py-1.5 text-sm tabular-nums transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy-800 disabled:cursor-not-allowed disabled:opacity-30 ${
            selected ? 'bg-brand-600 font-semibold text-white hover:bg-brand-700' : 'text-slate-700 hover:bg-slate-100'
        }`;

    const column = (label, ref, children) => (
        <div className="flex min-w-[4.5rem] flex-1 flex-col">
            <p className="pb-1 text-center text-[11px] font-medium uppercase tracking-wide text-slate-400">{label}</p>
            <div ref={ref} role="group" aria-label={label} className={`relative space-y-0.5 overflow-y-auto overscroll-contain pr-0.5 ${heightClass}`}>
                {children}
            </div>
        </div>
    );

    return (
        <div className="flex gap-2">
            {column(
                'Hour',
                hoursRef,
                Array.from({ length: 24 }, (_, h) => (
                    <button
                        key={h}
                        type="button"
                        aria-pressed={h === hour}
                        disabled={hourDisabled(h)}
                        onKeyDown={onKeyDown}
                        onClick={() => onChange(`${pad(h)}:${pad(minute ?? 0)}`)}
                        className={option(h === hour)}
                    >
                        {hourLabel(h)}
                    </button>
                )),
            )}
            {column(
                'Minute',
                minutesRef,
                minutes.map((m) => (
                    <button
                        key={m}
                        type="button"
                        aria-pressed={m === minute}
                        disabled={minuteDisabled(m)}
                        onKeyDown={onKeyDown}
                        onClick={() => {
                            onChange(`${pad(hour ?? DEFAULT_HOUR)}:${pad(m)}`);
                            onMinutePicked?.();
                        }}
                        className={option(m === minute)}
                    >
                        {pad(m)}
                    </button>
                )),
            )}
        </div>
    );
}

const TimePicker = forwardRef(function TimePicker(
    {
        type = 'time',
        value,
        defaultValue,
        onChange,
        name,
        id,
        error = false,
        disabled = false,
        required = false,
        min,
        max,
        step,
        placeholder,
        className = '',
        ...props
    },
    ref,
) {
    const [current, emit] = useFieldValue({ value, defaultValue, onChange, name, type });
    const buttonRef = useRef(null);
    const time = current.slice(0, 5);
    const display = formatTime(time);
    // The native `step` attribute is in seconds; anything under a minute
    // still lists every minute.
    const minuteStep = step ? Math.max(1, Math.round(Number(step) / 60)) : 5;

    const footerButton = 'rounded-md px-2 py-1 text-xs font-medium transition';

    return (
        <Popover className={wrapperClass(className)}>
            <PopoverButton
                ref={(node) => {
                    buttonRef.current = node;
                    assignRef(ref, node);
                }}
                id={id}
                disabled={disabled}
                className={triggerClass(error)}
                {...props}
            >
                <span className={`min-w-0 flex-1 truncate ${display ? 'text-slate-900' : 'text-slate-400'}`}>{display || placeholder || 'Select time'}</span>
                <Clock className="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
            </PopoverButton>

            <FormValueInput name={name} value={current} required={required} disabled={disabled} buttonRef={buttonRef} />

            <PopoverPanel anchor={{ to: 'bottom start', gap: 6 }} transition className={`${panelClass} w-56`}>
                {({ close }) => (
                    <>
                        <TimeColumns value={time} onChange={emit} minuteStep={minuteStep} min={min} max={max} focusOnOpen onMinutePicked={close} />
                        <div className="mt-3 flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
                            <div className="flex gap-1">
                                {!required && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            emit('');
                                            close();
                                        }}
                                        className={`${footerButton} text-slate-500 hover:bg-slate-100 hover:text-slate-700`}
                                    >
                                        Clear
                                    </button>
                                )}
                                <button
                                    type="button"
                                    onClick={() => {
                                        const now = new Date();
                                        emit(`${pad(now.getHours())}:${pad(now.getMinutes())}`);
                                    }}
                                    className={`${footerButton} text-brand-700 hover:bg-brand-50`}
                                >
                                    Now
                                </button>
                            </div>
                            <button
                                type="button"
                                onClick={() => close()}
                                className="rounded-md bg-navy-800 px-3 py-1 text-xs font-semibold text-white transition hover:bg-navy-900"
                            >
                                Done
                            </button>
                        </div>
                    </>
                )}
            </PopoverPanel>
        </Popover>
    );
});

// Opts this primitive in to FormField's automatic label / ARIA wiring.
TimePicker.isFormControl = true;

export default TimePicker;
