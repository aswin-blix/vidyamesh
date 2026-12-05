<template>
    <div>
        <PageHeader :title="$t('console.impersonation.title')" :subtitle="$t('console.impersonation.intro')" />

        <DataTable
            :columns="columns"
            :rows="rows"
            :total="rows.length"
            :per-page="Math.max(rows.length, 1)"
            :loading="loading"
            :error="error"
            :caption="$t('console.impersonation.title')"
            storage-key="console.support-sessions"
            @retry="load"
        >
            <template #cell-as="{ row }">
                {{ row.as || '—' }}
                <span class="d-block small text-body-secondary">{{ row.school?.name }}</span>
            </template>
            <template #cell-by="{ value }">{{ value || '—' }}</template>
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
            <template #cell-actions="{ row }">
                <button v-if="row.running" type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('console.impersonation.end')}: ${row.as}`" :disabled="busy" @click="end(row)">{{ $t('console.impersonation.end') }}</button>
            </template>
            <template #empty>
                <EmptyState icon="user" :title="$t('supportSessions.none')" />
            </template>
        </DataTable>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { endImpersonation, fetchImpersonations } from '@/api/console';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { confirmAction } from '@/utils/confirm';
import { formatDateTime } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

/** Console → Support sessions: the latest 50 times staff signed in as a school user, and ending one (decision 76). */
export default {
    name: 'ConsoleSupportSessionsPage',
    components: { DataTable, EmptyState, PageHeader },
    data() {
        return { rows: [], loading: true, error: null, busy: false };
    },
    computed: {
        columns() {
            return [
                { key: 'as', label: this.$t('supportSessions.as'), required: true },
                { key: 'by', label: this.$t('supportSessions.by') },
                { key: 'reason', label: this.$t('supportSessions.reason') },
                { key: 'started_at', label: this.$t('supportSessions.started') },
                { key: 'state', label: this.$t('supportSessions.state') },
                { key: 'actions', label: this.$t('console.columns.actions'), align: 'end', required: true },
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
                this.rows = await fetchImpersonations();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        async end(row) {
            const ok = await confirmAction({
                title: this.$t('console.impersonation.endTitle', { name: row.as }),
                message: this.$t('console.impersonation.endMessage'),
                confirmLabel: this.$t('console.impersonation.end'),
                danger: true,
            });
            if (!ok) return;
            this.busy = true;
            try {
                await endImpersonation(row.id);
                notifySuccess(this.$t('console.impersonation.ended'));
                await this.load();
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
