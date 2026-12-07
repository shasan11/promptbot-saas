import { Listbox, Transition } from '@headlessui/react';
import { Check, ChevronDown } from 'lucide-react';
import { Fragment } from 'react';
import IntegrationIcon from './IntegrationIcon';

/**
 * A native <select> can't show a per-option icon — browsers render <option>
 * with plain text no matter what CSS reaches it. Picking the app to connect
 * to is the first, most identity-driven choice in this form, so it gets a
 * real listbox instead: the trigger and every row carry the app's actual icon,
 * the same one used across the catalog and connection list.
 */
export default function IntegrationSelect({ integrations, value, onChange, id, ...buttonProps }) {
    const selected = integrations.find((integration) => String(integration.id) === String(value)) || integrations[0];

    return (
        <Listbox value={value != null ? String(value) : ''} onChange={onChange}>
            <div className="relative">
                <Listbox.Button
                    id={id}
                    {...buttonProps}
                    className="flex h-11 w-full items-center gap-2.5 rounded-lg border border-slate-300 bg-white pl-2.5 pr-9 text-left shadow-soft transition hover:border-slate-400 focus:outline-none focus:ring-2 focus:ring-navy-800 sm:text-sm"
                >
                    {selected ? (
                        <>
                            <IntegrationIcon integrationKey={selected.key} name={selected.name} size="sm" />
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-sm font-semibold text-slate-900">{selected.name}</span>
                                <span className="block truncate text-xs text-slate-500">{selected.category}</span>
                            </span>
                        </>
                    ) : (
                        <span className="flex-1 text-sm text-slate-400">Choose an app…</span>
                    )}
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
                    <Listbox.Options className="absolute z-20 mt-1.5 max-h-80 w-full overflow-auto rounded-xl border border-slate-200 bg-white p-1.5 shadow-[0_16px_40px_rgb(15_23_42_/_0.12)] focus:outline-none">
                        {integrations.map((integration) => (
                            <Listbox.Option
                                key={integration.id}
                                value={String(integration.id)}
                                disabled={integration.is_available === false}
                                className={({ active, disabled }) => `flex items-center gap-2.5 rounded-lg px-2 py-2 ${disabled ? 'cursor-not-allowed opacity-50' : 'cursor-pointer'} ${active && !disabled ? 'bg-brand-50' : ''}`}
                            >
                                {({ selected: isSelected }) => (
                                    <>
                                        <IntegrationIcon integrationKey={integration.key} name={integration.name} size="sm" />
                                        <span className="min-w-0 flex-1">
                                            <span className={`block truncate text-sm ${isSelected ? 'font-semibold text-brand-800' : 'font-medium text-slate-800'}`}>
                                                {integration.name}
                                            </span>
                                            <span className="block truncate text-xs text-slate-500">{integration.is_available === false ? 'Coming soon' : integration.category}</span>
                                        </span>
                                        {isSelected && <Check className="h-4 w-4 shrink-0 text-brand-600" aria-hidden="true" />}
                                    </>
                                )}
                            </Listbox.Option>
                        ))}
                    </Listbox.Options>
                </Transition>
            </div>
        </Listbox>
    );
}
