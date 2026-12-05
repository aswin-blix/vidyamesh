<template>
    <div>
        <PageHeader :title="$t('console.signups.title')" :subtitle="waiting ? $t('console.signups.waiting', { count: waiting }) : $t('console.signups.intro')" />

        <DataTable
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="page"
            :per-page="25"
            :loading="loading"
            :error="error"
            :caption="$t('console.signups.title')"
            storage-key="console.signups"
            @update:page="(p) => { page = p; load(); }"
            @retry="load"
        >
            <template #filters>
                <div class="vm-filter">
                    <label for="signup-search" class="form-label">{{ $t('console.signups.search') }}</label>
                    <input id="signup-search" v-model="search" type="search" class="form-control" :placeholder="$t('console.signups.searchHint')" @input="searchSoon">
                </div>
                <div class="vm-filter">
                    <label for="signup-status" class="form-label">{{ $t('console.organizations.status') }}</label>
                    <select id="signup-status" v-model="status" class="form-select" @change="reload">
                        <option value="">{{ $t('console.organizations.anyStatus') }}</option>
                        <option v-for="s in statuses" :key="s" :value="s">{{ $t(`console.statuses.${s}`) }}</option>
                    </select>
                </div>
            </template>
            <template #cell-organization_name="{ row }">
                <router-link :to="{ name: 'console-signup', params: { id: row.id } }">{{ row.organization_name }}</router-link>
                <span class="d-block small text-body-secondary">{{ row.school_name }}</span>
            </template>
            <template #cell-place="{ row }">{{ row.city }}, {{ row.state }}</template>
            <template #cell-board="{ value }">{{ $t(`signup.boards.${value}`) }}</template>
            <template #cell-plan="{ value }">{{ value || '—' }}</template>
            <template #cell-status="{ value }"><StatusBadge :status="value" /></template>
            <template #cell-submitted_at="{ row }">{{ row.submitted_at ? formatDateTime(row.submitted_at) : '—' }}</template>
            <template #empty>
                <EmptyState icon="inbox" :title="status === 'submitted' && !search ? $t('console.signups.noneWaiting') : $t('console.signups.noMatch')" />
            </template>
        </DataTable>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchSignUps } from '@/api/console';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { formatDateTime } from '@/utils/format';
import StatusBadge from './StatusBadge.vue';

/** Console → Sign-ups: schools asking to join, waiting ones first (decision 74). */
export default {
    name: 'SignUpsPage',
    components: { DataTable, EmptyState, PageHeader, StatusBadge },
    data() {
        return {
            rows: [],
            total: 0,
            waiting: 0,
            page: 1,
            loading: true,
            error: null,
            search: '',
            // Opens on the sign-ups waiting for a decision.
            status: 'submitted',
            timer: null,
            statuses: ['submitted', 'changes_requested', 'draft', 'approved', 'rejected'],
        };
    },
    computed: {
        columns() {
            return [
                { key: 'organization_name', label: this.$t('console.columns.organization'), required: true },
                { key: 'place', label: this.$t('console.signups.place') },
                { key: 'board', label: this.$t('signup.fields.board') },
                { key: 'plan', label: this.$t('console.columns.plan') },
                { key: 'status', label: this.$t('console.columns.status') },
                { key: 'submitted_at', label: this.$t('console.signups.submitted') },
            ];
        },
    },
    created() {
        this.load();
    },
    beforeUnmount() {
        clearTimeout(this.timer);
    },
    methods: {
        formatDateTime,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchSignUps({ page: this.page, search: this.search || undefined, status: this.status || undefined });
                this.rows = result.data;
                this.total = result.meta.total;
                this.waiting = result.meta.waiting;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        reload() {
            this.page = 1;
            this.load();
        },
        searchSoon() {
            clearTimeout(this.timer);
            this.timer = setTimeout(this.reload, 300);
        },
    },
};
</script>
