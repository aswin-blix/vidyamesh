<template>
    <div v-if="messages.length" class="alert alert-danger" role="alert" tabindex="-1">
        <p class="fw-semibold mb-1">{{ $t('form.errorsTitle') }}</p>
        <ul class="mb-0 ps-3">
            <li v-for="text in messages" :key="text">{{ text }}</li>
        </ul>
    </div>
</template>

<script>
/** A summary of what to fix, at the top of a form. `errors` is Laravel's {field: [messages]}. */
export default {
    name: 'FormErrors',
    props: {
        errors: { type: Object, default: () => ({}) },
        message: { type: String, default: null },
    },
    computed: {
        messages() {
            const list = Object.values(this.errors || {}).flat();
            return list.length ? [...new Set(list)] : (this.message ? [this.message] : []);
        },
    },
};
</script>
