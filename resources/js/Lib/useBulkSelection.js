import { useCallback, useMemo, useState } from 'react';

/**
 * Row selection for a list screen.
 *
 * Triage is batch work, but only a handful of list screens offered any way to
 * act on more than one row, so reassigning or closing thirty conversations
 * meant thirty round trips. This is the shared piece so each list adds
 * selection the same way rather than inventing its own.
 *
 * Selection is keyed on id and reset when the visible page changes — carrying
 * a selection across a filter change would let someone act on rows they can no
 * longer see, which is the kind of surprise a bulk action must never spring.
 *
 * @param {Array<number|string>} visibleIds ids currently rendered.
 */
export default function useBulkSelection(visibleIds = []) {
    const [selected, setSelected] = useState([]);

    // Anything selected that has scrolled out of the current result set is
    // dropped, so `selected` can never contain a row the user cannot see.
    const active = useMemo(
        () => selected.filter((id) => visibleIds.includes(id)),
        [selected, visibleIds],
    );

    const toggle = useCallback((id) => {
        setSelected((current) => (current.includes(id)
            ? current.filter((value) => value !== id)
            : [...current, id]));
    }, []);

    const toggleAll = useCallback(() => {
        setSelected((current) => {
            const allSelected = visibleIds.length > 0 && visibleIds.every((id) => current.includes(id));

            return allSelected ? [] : [...visibleIds];
        });
    }, [visibleIds]);

    const clear = useCallback(() => setSelected([]), []);

    const allSelected = visibleIds.length > 0 && active.length === visibleIds.length;

    return {
        selected: active,
        count: active.length,
        isSelected: (id) => active.includes(id),
        toggle,
        toggleAll,
        clear,
        allSelected,
        // Drives the header checkbox's indeterminate state, which is what tells
        // someone at a glance that a partial selection exists.
        someSelected: active.length > 0 && !allSelected,
    };
}
