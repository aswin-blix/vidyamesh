import { toast } from 'vue3-toastify';

/** Short messages after an action: saved, failed. Text comes from i18n at the caller. */
export function notifySuccess(message) {
    toast.success(message, { autoClose: 3000 });
}

export function notifyError(message) {
    toast.error(message, { autoClose: 6000 });
}
