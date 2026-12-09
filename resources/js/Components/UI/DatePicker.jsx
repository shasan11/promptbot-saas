import { Popover, PopoverButton, PopoverPanel } from '@headlessui/react';
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { forwardRef, useEffect, useRef, useState } from 'react';
import { assignRef, formatTime, FormValueInput, pad, panelClass, triggerClass, useFieldValue, wrapperClass } from './pickerParts';
import { TimeColumns } from './TimePicker';

/*
 * A Tailwind-styled replacement for `<input type="date">` and
 * `<input type="datetime-local">`.
 *
 * The native pickers cannot be styled: every browser draws its own calendar,
 * which clashes with the rest of the UI and ignores the dark theme. This keeps
 * the native contract instead — the value is the same `YYYY-MM-DD` /
 * `YYYY-MM-DDTHH:mm` string, and `onChange` receives an event-shaped object
 * with `target.value` — so call sites written against the native input keep
 * working unchanged. `<Input type="date">` routes here automatically.
 */

const toKey = (y, m, d) => `${y}-${pad(m + 1)}-${pad(d)}`;

/** Parses `YYYY-MM-DD` as a local calendar date, never through UTC. */
function parseKey(key) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(key || '');
    if (!match) return null;
    const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
    return Number.isNaN(date.getTime()) ? null : date;
}

const keyOf = (date) => toKey(date.getFullYear(), date.getMonth(), date.getDate());
const addDays = (date, days) => new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
const addMonths = (date, months) => {
    const target = new Date(date.getFullYear(), date.getMonth() + months, 1);
    const lastDay = new Date(target.getFullYear(), target.getMonth() + 1, 0).getDate();
    return new Date(target.getFullYear(), target.getMonth(), Math.min(date.getDate(), lastDay));
};

function splitValue(value, withTime) {
    const text = String(value ?? '');
    if (!withTime) return [text.slice(0, 10), ''];
    const [date = '', time = ''] = text.split('T');
    return [date, time.slice(0, 5)];
}

function formatDisplay(dateKey, time) {
    const date = parseKey(dateKey);
    if (!date) return '';
    const label = date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    return time ? `${label}, ${formatTime(time)}` : label;
}

const WEEKDAYS = Array.from({ length: 7 }, (_, i) => new Date(2023, 0, 1 + i).toLocaleDateString(undefined, { weekday: 'short' }).slice(0, 2));

/** The time a new datetime gets when only a day has been picked. */
const DEFAULT_TIME = '09:00';

const DatePicker = forwardRef(function DatePicker(
    {
        type = 'date',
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
    const withTime = type === 'datetime-local';
    const [current, emit] = useFieldValue({ value, defaultValue, onChange, name, type });
    const [dateKey, time] = splitValue(current, withTime);
    const buttonRef = useRef(null);

    const display = formatDisplay(dateKey, withTime ? time : '');
    const minKey = min ? String(min).slice(0, 10) : null;
    const maxKey = max ? String(max).slice(0, 10) : null;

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
                <span className={`min-w-0 flex-1 truncate ${display ? 'text-slate-900' : 'text-slate-400'}`}>
                    {display || placeholder || (withTime ? 'Select date & time' : 'Select date')}
                </span>
                <CalendarDays className="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
            </PopoverButton>

            <FormValueInput name={name} value={current} required={required} disabled={disabled} buttonRef={buttonRef} />

            <PopoverPanel
                anchor={{ to: 'bottom start', gap: 6 }}
                transition
                className={`${panelClass} ${withTime ? 'w-max max-w-[calc(100vw-1rem)]' : 'w-72'}`}
            >
                {({ close }) => (
                    <Calendar
                        selectedKey={dateKey}
                        withTime={withTime}
                        required={required}
                        minKey={minKey}
                        maxKey={maxKey}
                        onPick={(key) => {
                            if (withTime) {
                                emit(`${key}T${time || DEFAULT_TIME}`);
                            } else {
                                emit(key);
                                close();
                            }
                        }}
                        timeColumns={
                            withTime && (
                                <TimeColumns
                                    value={time}
                                    onChange={(nextTime) => emit(`${dateKey || keyOf(new Date())}T${nextTime}`)}
                                    minuteStep={step ? Math.max(1, Math.round(Number(step) / 60)) : 5}
                                    heightClass="h-[16.5rem]"
                                />
                            )
                        }
                        onClear={() => {
                            emit('');
                            close();
                        }}
                        onDone={() => close()}
                    />
                )}
            </PopoverPanel>
        </Popover>
    );
});

function Calendar({ selectedKey, withTime, required, minKey, maxKey, onPick, timeColumns, onClear, onDone }) {
    const todayKey = keyOf(new Date());
    const initial = parseKey(selectedKey) || new Date();
    const [focused, setFocused] = useState(initial);
    const gridRef = useRef(null);
    // Focus follows the active day on open and during keyboard navigation,
    // but not when the month arrows are clicked: that would pull focus off
    // the arrow a keyboard user is pressing repeatedly.
    const shouldFocus = useRef(true);

    const viewYear = focused.getFullYear();
    const viewMonth = focused.getMonth();
    const firstOfMonth = new Date(viewYear, viewMonth, 1);
    const gridStart = addDays(firstOfMonth, -firstOfMonth.getDay());
    const days = Array.from({ length: 42 }, (_, i) => addDays(gridStart, i));
    const focusedKey = keyOf(focused);

    const isDisabled = (key) => (minKey && key < minKey) || (maxKey && key > maxKey);

    useEffect(() => {
        if (!shouldFocus.current) return;
        gridRef.current?.querySelector(`[data-day="${focusedKey}"]`)?.focus();
        shouldFocus.current = false;
    }, [focusedKey]);

    const onKeyDown = (event) => {
        const steps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
        let next = null;
        if (event.key in steps) next = addDays(focused, steps[event.key]);
        else if (event.key === 'Home') next = addDays(focused, -focused.getDay());
        else if (event.key === 'End') next = addDays(focused, 6 - focused.getDay());
        else if (event.key === 'PageUp') next = addMonths(focused, event.shiftKey ? -12 : -1);
        else if (event.key === 'PageDown') next = addMonths(focused, event.shiftKey ? 12 : 1);
        if (next) {
            event.preventDefault();
            shouldFocus.current = true;
            setFocused(next);
        }
    };

    const monthLabel = firstOfMonth.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
    const navButton =
        'inline-flex h-8 w-8 items-center justify-center rounded-md text-slate-500 transition hover:bg-slate-100 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy-800';

    return (
        <div>
            <div className="flex flex-col gap-3 sm:flex-row">
                <div className="w-[16.5rem] shrink-0">
                    <div className="mb-2 flex items-center justify-between">
                        <button type="button" className={navButton} onClick={() => setFocused(addMonths(focused, -1))} aria-label="Previous month">
                            <ChevronLeft className="h-4 w-4" aria-hidden="true" />
                        </button>
                        <p className="text-sm font-semibold text-slate-900" aria-live="polite">
                            {monthLabel}
                        </p>
                        <button type="button" className={navButton} onClick={() => setFocused(addMonths(focused, 1))} aria-label="Next month">
                            <ChevronRight className="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>

                    <div className="grid grid-cols-7 text-center text-[11px] font-medium uppercase tracking-wide text-slate-400">
                        {WEEKDAYS.map((day) => (
                            <span key={day} className="py-1">
                                {day}
                            </span>
                        ))}
                    </div>

                    <div ref={gridRef} role="group" aria-label={monthLabel} className="grid grid-cols-7 gap-y-0.5">
                        {days.map((day) => {
                            const key = keyOf(day);
                            const inMonth = day.getMonth() === viewMonth;
                            const selected = key === selectedKey;
                            const today = key === todayKey;
                            const disabled = isDisabled(key);
                            return (
                                <button
                                    key={key}
                                    type="button"
                                    data-day={key}
                                    tabIndex={key === focusedKey ? 0 : -1}
                                    disabled={disabled}
                                    aria-pressed={selected}
                                    onKeyDown={onKeyDown}
                                    aria-label={day.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })}
                                    onClick={() => {
                                        setFocused(day);
                                        onPick(key);
                                    }}
                                    className={`mx-auto flex h-9 w-9 items-center justify-center rounded-md text-sm tabular-nums transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy-800 disabled:cursor-not-allowed disabled:opacity-30 ${
                                        selected
                                            ? 'bg-brand-600 font-semibold text-white hover:bg-brand-700'
                                            : today
                                              ? 'font-semibold text-brand-700 ring-1 ring-inset ring-brand-200 hover:bg-brand-50'
                                              : inMonth
                                                ? 'text-slate-700 hover:bg-slate-100'
                                                : 'text-slate-400 hover:bg-slate-50'
                                    }`}
                                >
                                    {day.getDate()}
                                </button>
                            );
                        })}
                    </div>
                </div>

                {timeColumns && <div className="border-t border-slate-100 pt-3 sm:border-l sm:border-t-0 sm:pl-3 sm:pt-0">{timeColumns}</div>}
            </div>

            <div className="mt-3 flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
                <div className="flex gap-1">
                    {!required && (
                        <button
                            type="button"
                            onClick={onClear}
                            className="rounded-md px-2 py-1 text-xs font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-700"
                        >
                            Clear
                        </button>
                    )}
                    {!isDisabled(todayKey) && (
                        <button
                            type="button"
                            onClick={() => {
                                setFocused(new Date());
                                onPick(todayKey);
                            }}
                            className="rounded-md px-2 py-1 text-xs font-medium text-brand-700 transition hover:bg-brand-50"
                        >
                            Today
                        </button>
                    )}
                </div>
                {withTime && (
                    <button
                        type="button"
                        onClick={onDone}
                        className="rounded-md bg-navy-800 px-3 py-1 text-xs font-semibold text-white transition hover:bg-navy-900"
                    >
                        Done
                    </button>
                )}
            </div>
        </div>
    );
}

// Opts this primitive in to FormField's automatic label / ARIA wiring.
DatePicker.isFormControl = true;

export default DatePicker;
