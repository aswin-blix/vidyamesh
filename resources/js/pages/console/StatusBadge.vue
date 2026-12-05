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
    trial: 'text-bg-info',
    expired: 'text-bg-danger',
    cancelled: 'text-bg-secondary',
    // Sign-ups (decision 74).
    draft: 'text-bg-light border',
    submitted: 'text-bg-warning',
    changes_requested: 'text-bg-info',
    approved: 'text-bg-success',
    rejected: 'text-bg-secondary',
    // Implementation tracker items (decision 75).
    not_started: 'text-bg-light border',
    in_progress: 'text-bg-info',
    waiting: 'text-bg-warning',
    done: 'text-bg-success',
    not_needed: 'text-bg-secondary',
};

/** An organization's, school's, subscription's, sign-up's or checklist item's status, coloured by how much it needs attention. */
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
