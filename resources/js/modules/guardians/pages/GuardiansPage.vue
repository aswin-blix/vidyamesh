<template>
    <div>
        <PageHeader :title="$t('guardians.title')" :subtitle="$t('guardians.intro')" />
        <DataTable
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="page"
            :per-page="50"
            :loading="loading"
            :error="error"
            :caption="$t('guardians.caption')"
            storage-key="guardians.list"
            @update:page="(p) => { page = p; load(); }"
            @retry="load"
        >
            <template #filters>
                <div class="vm-filter">
                    <label for="guardian-search" class="form-label">{{ $t('students.search') }}</label>
                    <input id="guardian-search" v-model="search" type="search" class="form-control" :placeholder="$t('guardians.searchHint')" @input="searchSoon">
                </div>
            </template>
            <template #cell-full_name="{ row }">
                <router-link :to="{ name: 'guardian', params: { id: row.id } }">{{ row.full_name }}</router-link>
                <span v-if="row.name_local" class="d-block small text-body-secondary">{{ row.name_local }}</span>
            </template>
            <template #cell-mobile="{ value }">{{ formatMobile(value) || '—' }}</template>
            <template #cell-children="{ value }">
                <span v-for="(child, i) in value" :key="child.id">{{ i ? ', ' : '' }}{{ child.name }} ({{ child.section || '—' }})</span>
            </template>
            <template #empty>
                <EmptyState icon="users" :title="search ? $t('guardians.noMatch') : $t('guardians.empty')" :text="search ? null : $t('guardians.emptyHelp')" />
            </template>
        </DataTable>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchGuardians } from '@/api/guardians';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { formatMobile } from '../guardians';

/** Guardians: the school's guardians by name, searched by name or mobile number (decision 94). Each opens the family view. */
export default {
    name: 'GuardiansPage',
    components: { DataTable, EmptyState, PageHeader },
    data() {
        return { search: '', rows: [], total: 0, page: 1, loading: false, error: null, timer: null };
    },
    computed: {
        columns() {
            return [
                { key: 'full_name', label: this.$t('guardians.fullName'), required: true },
                { key: 'mobile', label: this.$t('guardians.mobile') },
                { key: 'children', label: this.$t('guardians.children') },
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
        formatMobile,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchGuardians({ search: this.search || undefined, page: this.page });
                this.rows = result.data;
                this.total = result.meta.total;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        searchSoon() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => { this.page = 1; this.load(); }, 300);
        },
    },
};
</script>
