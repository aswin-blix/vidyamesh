<template>
    <div>
        <PageHeader :title="$t('supportSessions.title')" :subtitle="$t('supportSessions.intro')" />

        <DataTable
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="page"
            :per-page="25"
            :loading="loading"
            :error="error"
            :caption="$t('supportSessions.title')"
            storage-key="access.support-sessions"
            @update:page="(p) => { page = p; load(); }"
            @retry="load"
        >
            <template #cell-by="{ value }">{{ value || '—' }}</template>
            <template #cell-as="{ value }">{{ value || '—' }}</template>
            <template #cell-reason="{ value }"><span style="white-space: pre-line">{{ value }}</span></template>
            <template #cell-started_at="{ value }">{{ formatDateTime(value) }}</template>
            <template #cell-state="{ row }">
                <template v-if="row.running">
                    <span class="badge text-bg-success">{{ $t('supportSessions.running') }}</span>
                    <span class="d-block small text-body-secondary">{{ $t('supportSessions.until', { time: formatDateTime(row.expires_at) }) }}</span>
                </template>
                <template v-else>
                    {{ $t(`supportSessions.ends.${row.end_reason}`) }}
                    <span class="d-block small text-body-secondary">{{ formatDateTime(row.ended_at) }}</span>
                </template>
            </template>
            <template #empty>
                <EmptyState icon="user" :title="$t('supportSessions.none')" />
            </template>
        </DataTable>
    </div>
</template>

<script>
import { fetchSupportSessions } from '@/api/access';
import { errorMessage } from '@/api/client';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { formatDateTime } from '@/utils/format';

/** Support sessions: each time Vidyamesh staff signed in as someone at this school, why, and for how long (decision 76). */
export default {
    name: 'SupportSessionsPage',
    components: { DataTable, EmptyState, PageHeader },
    data() {
        return { rows: [], total: 0, page: 1, loading: true, error: null };
    },
    computed: {
        columns() {
            return [
                { key: 'by', label: this.$t('supportSessions.by'), required: true },
                { key: 'as', label: this.$t('supportSessions.as') },
                { key: 'reason', label: this.$t('supportSessions.reason') },
                { key: 'started_at', label: this.$t('supportSessions.started') },
                { key: 'state', label: this.$t('supportSessions.state') },
            ];
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDateTime,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchSupportSessions({ page: this.page });
                this.rows = result.data;
                this.total = result.meta.total;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>
