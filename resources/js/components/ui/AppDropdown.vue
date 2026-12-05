<template>
    <div ref="root" class="dropdown" :class="{ show: open }" @keydown.esc="close(true)">
        <button
            ref="toggle"
            type="button"
            :class="buttonClass"
            :aria-expanded="open"
            aria-haspopup="true"
            :aria-label="ariaLabel"
            @click="open = !open"
        >
            <slot name="button" />
        </button>
        <div v-if="open" class="dropdown-menu show shadow-sm" :class="{ 'dropdown-menu-end': end }" style="min-width: 14rem" @click="onMenuClick">
            <slot :close="close" />
        </div>
    </div>
</template>

<script>
/**
 * A button that opens a menu. Closes on Escape, on a click outside, and after
 * choosing an item (unless the item is marked data-keep-open).
 */
export default {
    name: 'AppDropdown',
    props: {
        buttonClass: { type: String, default: 'btn btn-light btn-sm' },
        ariaLabel: { type: String, default: null },
        end: { type: Boolean, default: false },
    },
    data() {
        return { open: false };
    },
    watch: {
        open(value) {
            if (value) {
                document.addEventListener('click', this.onOutside, true);
                this.$nextTick(() => this.$el.querySelector('.dropdown-menu a, .dropdown-menu button, .dropdown-menu input')?.focus());
            } else {
                document.removeEventListener('click', this.onOutside, true);
            }
        },
    },
    beforeUnmount() {
        document.removeEventListener('click', this.onOutside, true);
    },
    methods: {
        close(returnFocus = false) {
            this.open = false;
            if (returnFocus) this.$refs.toggle?.focus();
        },
        onOutside(event) {
            if (!this.$refs.root.contains(event.target)) this.close();
        },
        onMenuClick(event) {
            const item = event.target.closest('a, button');
            if (item && !item.closest('[data-keep-open]')) this.close();
        },
    },
};
</script>
