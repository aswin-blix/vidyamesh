/** A batch's status as a badge (decision 84). */
export function statusClass(status) {
    return {
        completed: 'text-bg-success',
        checked: 'text-bg-info',
        failed: 'text-bg-danger',
        rolled_back: 'text-bg-secondary',
    }[status] ?? 'text-bg-light border';
}

/** Statuses the server is still working through: the page asks again until they pass. */
export const WORKING = ['reading', 'checking', 'running'];
