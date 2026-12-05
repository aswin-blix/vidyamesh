import { useSessionStore } from '@/stores/session';

/**
 * v-can="'access.role.manage'" hides an element unless the signed-in person holds
 * the permission here. Hiding is a convenience; the server still decides.
 */
function apply(el, binding) {
    el.hidden = !useSessionStore().can(binding.value);
}

export default {
    mounted: apply,
    updated: apply,
};
