import { useUiStore } from '@/stores/ui';

/**
 * Asks the person to confirm an action. Resolves true or false.
 *
 *   if (await confirmAction({ title, message, confirmLabel, danger: true })) { ... }
 */
export function confirmAction(options) {
    return useUiStore().ask(options);
}
