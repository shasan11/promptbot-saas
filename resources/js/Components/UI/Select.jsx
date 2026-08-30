import { Listbox, Transition } from '@headlessui/react';
import { Check, ChevronDown } from 'lucide-react';
import { Children, Fragment, forwardRef, isValidElement, useMemo } from 'react';

/**
 * Reads the same markup a native <select> takes — <option> and <optgroup>
 * children — so every existing call site keeps working unchanged. A native
 * <select> renders its <option> list with the browser's own UI, which can't
 * be styled (no icons, no capitalization override that survives platform
 * theming). This flattens that markup into plain data instead, so the actual
 * dropdown can be built from scratch in Tailwind.
 */
function optionsFromChildren(children) {
    const options = [];

    Children.forEach(children, (child) => {
        if (!isValidElement(child)) return;

        if (child.type === 'optgroup') {
            Children.forEach(child.props.children, (option) => {
                if (isValidElement(option) && option.type === 'option') {
                    options.push({ value: option.props.value ?? option.props.children, label: option.props.children, group: child.props.label });
                }
            });
            return;
        }

        if (child.type === 'option') {
            options.push({ value: child.props.value ?? child.props.children, label: child.props.children, group: null });
        }
    });

    return options;
}

const Select = forwardRef(function Select({ error = false, className = '', children, value, onChange, disabled = false, id, ...rest }, ref) {
    const options = useMemo(() => optionsFromChildren(children), [children]);
    const selected = options.find((option) => String(option.value) === String(value));

    // Headless UI's Listbox hands onChange the raw value. Every call site in
    // the app was written against native <select> and reads event.target.value
    // — shimming that shape here means none of them need to change.
    const handleChange = (nextValue) => onChange?.({ target: { value: nextValue } });

    let lastGroup;

    return (
        <Listbox value={value != null ? String(value) : ''} onChange={handleChange} disabled={disabled}>
            <div className={`relative ${className}`}>
                <Listbox.Button
                    ref={ref}
                    id={id}
                    {...rest}
                    className={`flex h-10 w-full items-center justify-between gap-2 rounded-lg border bg-white pl-3 pr-9 text-left shadow-soft transition focus:outline-none focus:ring-2 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400 sm:text-sm ${
                        error ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500' : 'border-slate-300 hover:border-slate-400 focus:border-navy-800 focus:ring-navy-800'
                    }`}
                >
                    <span className="truncate capitalize">{selected?.label ?? ''}</span>
                </Listbox.Button>

                <ChevronDown className="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />

                <Transition
                    as={Fragment}
                    enter="transition ease-out duration-100"
                    enterFrom="translate-y-1 opacity-0"
                    enterTo="translate-y-0 opacity-100"
                    leave="transition ease-in duration-75"
                    leaveFrom="opacity-100"
                    leaveTo="opacity-0"
                >
                    <Listbox.Options className="absolute z-20 mt-1.5 max-h-72 w-full overflow-auto rounded-xl border border-slate-200 bg-white p-1.5 shadow-[0_16px_40px_rgb(15_23_42_/_0.12)] focus:outline-none sm:text-sm">
                        {options.map((option) => {
                            const showGroupHeader = option.group !== lastGroup;
                            lastGroup = option.group;

                            return (
                                <Fragment key={`${option.group ?? ''}-${option.value}`}>
                                    {showGroupHeader && option.group && (
                                        <p className="mt-1.5 px-2 pb-1 text-[10px] font-bold uppercase tracking-wide text-slate-400 first:mt-0">{option.group}</p>
                                    )}
                                    <Listbox.Option
                                        value={String(option.value)}
                                        className={({ active }) => `flex cursor-pointer items-center justify-between gap-2 rounded-lg px-2.5 py-2 capitalize ${active ? 'bg-brand-50' : ''}`}
                                    >
                                        {({ selected: isSelected }) => (
                                            <>
                                                <span className={`truncate ${isSelected ? 'font-semibold text-brand-800' : 'text-slate-700'}`}>{option.label}</span>
                                                {isSelected && <Check className="h-4 w-4 shrink-0 text-brand-600" aria-hidden="true" />}
                                            </>
                                        )}
                                    </Listbox.Option>
                                </Fragment>
                            );
                        })}
                    </Listbox.Options>
                </Transition>
            </div>
        </Listbox>
    );
});

// Opts this primitive in to FormField's automatic label / ARIA wiring. React's
// cloneElement (in FormField) attaches id/aria props to this component element,
// which forwards them (via ...rest) onto the real Listbox.Button below.
Select.isFormControl = true;

export default Select;
