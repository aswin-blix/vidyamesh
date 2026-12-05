<template>
    <span class="badge" :class="tone">{{ $t(`console.statuses.${status}`) }}</span>
</template>

<script>
const TONES = {
    pending: 'text-bg-warning',
    active: 'text-bg-success',
    grace: 'text-bg-warning',
    suspended: 'text-bg-danger',
    leaving: 'text-bg-secondary',
    deleted: 'text-bg-secondary',
    setup: 'text-bg-info',
    closed: 'text-bg-secondary',
};

/** An organization's or school's status, coloured by how much it needs attention. */
export default {
    name: 'StatusBadge',
    props: {
        status: { type: String, required: true },
    },
    computed: {
        tone() {
            return TONES[this.status] || 'text-bg-light border';
        },
    },
};
</script>
