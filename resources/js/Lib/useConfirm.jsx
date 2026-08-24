import { useCallback, useState } from 'react';
import DangerConfirmDialog from '@/Components/UI/DangerConfirmDialog';

/**
 * Confirmation for a destructive action, without hand-rolling dialog state.
 *
 * `DangerConfirmDialog` already existed and is the right component, but using
 * it costs a piece of open/pending state and a block of JSX per call site —
 * which is why seven screens reached for `window.confirm()` instead. A native
 * confirm cannot explain what is about to happen, cannot be styled, cannot ask
 * the user to type a name, and can be permanently suppressed by the browser
 * ("prevent this page from creating additional dialogs"), at which point the
 * destructive action starts firing with no confirmation at all.
 *
 * This makes the good option the cheap one:
 *
 *     const [confirm, confirmDialog] = useConfirm();
 *     <Button onClick={() => confirm({ title: 'Delete X' }, () => router.delete(url))} />
 *     {confirmDialog}
 *
 * @returns {[Function, JSX.Element]} the opener and the element to render.
 */
export default function useConfirm() {
    const [state, setState] = useState(null);

    const confirm = useCallback((options, onConfirm) => {
        setState({ options, onConfirm });
    }, []);

    const cancel = useCallback(() => setState(null), []);

    const accept = useCallback(
        (reason) => {
            // Close first: the action usually triggers an Inertia visit, and
            // leaving the dialog mounted over the transition makes the whole
            // page feel like it hung.
            const pending = state;
            setState(null);
            pending?.onConfirm?.(reason);
        },
        [state],
    );

    const dialog = (
        <DangerConfirmDialog
            open={Boolean(state)}
            title={state?.options?.title || 'Are you sure?'}
            consequence={state?.options?.consequence}
            affected={state?.options?.affected}
            reversible={state?.options?.reversible ?? false}
            confirmation={state?.options?.confirmation}
            reasonRequired={state?.options?.reasonRequired ?? false}
            confirmLabel={state?.options?.confirmLabel || 'Confirm'}
            onConfirm={accept}
            onCancel={cancel}
        />
    );

    return [confirm, dialog];
}
