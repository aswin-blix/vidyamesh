<template>
    <div>
        <PageHeader :title="$t('console.implementation.title')" :subtitle="$t('console.implementation.intro')" />

        <DataTable
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="page"
            :per-page="25"
            :loading="loading"
            :error="error"
            :caption="$t('console.implementation.title')"
            storage-key="console.implementation"
            @update:page="(p) => { page = p; load(); }"
            @retry="load"
        >
            <template #filters>
                <div class="vm-filter">
                    <label for="implementation-search" class="form-label">{{ $t('console.implementation.search') }}</label>
                    <input id="implementation-search" v-model="search" type="search" class="form-control" :placeholder="$t('console.implementation.searchHint')" @input="searchSoon">
                </div>
                <div class="vm-filter">
                    <label for="implementation-stage" class="form-label">{{ $t('console.implementation.stage') }}</label>
                    <select id="implementation-stage" v-model="stage" class="form-select" @change="reload">
                        <option value="setup">{{ $t('console.implementation.stageSetup') }}</option>
                        <option value="all">{{ $t('console.implementation.stageAll') }}</option>
                    </select>
                </div>
            </template>
            <template #cell-name="{ row }">
                <router-link :to="{ name: 'console-school-implementation', params: { id: row.id } }">{{ row.name }}</router-link>
                <span class="d-block small text-body-secondary">{{ row.organization.name }}</span>
            </template>
            <template #cell-status="{ value }"><StatusBadge :status="value" /></template>
            <template #cell-progress="{ row }">
                <div class="d-flex align-items-center gap-2">
                    <div class="progress flex-grow-1" style="min-width: 80px; height: 8px" role="progressbar" :aria-label="$t('console.implementation.progressOf', { name: row.name })" :aria-valuenow="row.progress.closed" aria-valuemin="0" :aria-valuemax="row.progress.total">
                        <div class="progress-bar" :style="{ width: `${percent(row.progress)}%` }" />
                    </div>
                    <span class="small text-nowrap">{{ $t('console.implementation.closedOf', { closed: row.progress.closed, total: row.progress.total }) }}</span>
                </div>
            </template>
            <template #cell-blocking="{ row }">{{ row.progress.blocking_open }}</template>
            <template #cell-overdue="{ row }">
                <span :class="{ 'text-danger fw-semibold': row.progress.overdue > 0 }">{{ row.progress.overdue }}</span>
            </template>
            <template #cell-next_due_on="{ row }">{{ row.progress.next_due_on ? formatDate(row.progress.next_due_on) : '—' }}</template>
            <template #empty>
                <EmptyState icon="checklist" :title="stage === 'setup' && !search ? $t('console.implementation.noneSetup') : $t('console.implementation.noMatch')" />
            </template>
        </DataTable>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchImplementation } from '@/api/console';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { formatDate } from '@/utils/format';
import StatusBadge from './StatusBadge.vue';

/** Console → Implementation: how far each school has got with its go-live checklist (decision 75). */
export default {
    name: 'ImplementationPage',
    components: { DataTable, EmptyState, PageHeader, StatusBadge },
    data() {
        return {
            rows: [],
            total: 0,
            page: 1,
            loading: true,
            error: null,
            search: '',
            // Opens on the schools not live yet.
            stage: 'setup',
            timer: null,
        };
    },
    computed: {
        columns() {
            return [
                { key: 'name', label: this.$t('console.columns.school'), required: true },
                { key: 'status', label: this.$t('console.columns.status') },
                { key: 'progress', label: this.$t('console.implementation.progress') },
                { key: 'blocking', label: this.$t('console.implementation.blockingOpen'), align: 'end' },
                { key: 'overdue', label: this.$t('console.implementation.overdue'), align: 'end' },
                { key: 'next_due_on', label: this.$t('console.implementation.nextDue') },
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
        formatDate,
        percent(progress) {
            return progress.total ? Math.round((progress.closed / progress.total) * 100) : 0;
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchImplementation({ page: this.page, search: this.search || undefined, stage: this.stage });
                this.rows = result.data;
                this.total = result.meta.total;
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
