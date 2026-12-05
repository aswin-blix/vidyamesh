<template>
    <nav class="d-flex flex-wrap align-items-center justify-content-between gap-2" :aria-label="$t('table.pagination')">
        <span class="small text-body-secondary">{{ $t('table.showing', { from, to, total: formatNumber(total) }) }}</span>
        <ul class="pagination pagination-sm mb-0">
            <li class="page-item" :class="{ disabled: page <= 1 }">
                <button type="button" class="page-link" :disabled="page <= 1" @click="$emit('update:page', page - 1)">{{ $t('table.previous') }}</button>
            </li>
            <li class="page-item disabled"><span class="page-link">{{ $t('table.pageOf', { page, pages }) }}</span></li>
            <li class="page-item" :class="{ disabled: page >= pages }">
                <button type="button" class="page-link" :disabled="page >= pages" @click="$emit('update:page', page + 1)">{{ $t('table.next') }}</button>
            </li>
        </ul>
    </nav>
</template>

<script>
import { formatNumber } from '@/utils/format';

/** Previous / next with "page 2 of 7" and the row range. */
export default {
    name: 'PaginationBar',
    props: {
        page: { type: Number, required: true },
        perPage: { type: Number, required: true },
        total: { type: Number, required: true },
    },
    emits: ['update:page'],
    computed: {
        pages() {
            return Math.max(1, Math.ceil(this.total / this.perPage));
        },
        from() {
            return this.total === 0 ? 0 : (this.page - 1) * this.perPage + 1;
        },
        to() {
            return Math.min(this.total, this.page * this.perPage);
        },
    },
    methods: { formatNumber },
};
</script>
