<template>
    <div>
        <PageHeader :title="$t('staff.title')" :subtitle="whole ? $t('staff.intro') : $t('staff.directoryIntro')">
            <template #actions>
                <router-link v-if="canAdd" :to="{ name: 'staff-add' }" class="btn btn-primary">{{ $t('staff.add') }}</router-link>
            </template>
        </PageHeader>

        <ErrorState v-if="!choices && error" :message="error" @retry="start" />
        <DataTable
            v-else
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="page"
            :per-page="50"
            :loading="loading || !choices"
            :error="error"
            :caption="$t('staff.caption')"
            storage-key="staff.list"
            @update:page="(p) => { page = p; load(); }"
            @retry="load"
        >
            <template #filters>
                <div class="vm-filter">
                    <label for="staff-search" class="form-label">{{ $t('staff.search') }}</label>
                    <input id="staff-search" v-model="search" type="search" class="form-control" :placeholder="$t('staff.searchHint')" @input="searchSoon">
                </div>
                <div class="vm-filter">
                    <SelectField v-model="filters.department" :label="$t('staff.department')" :options="listOptions('departments')" @update:model-value="reload" />
                </div>
                <div class="vm-filter">
                    <SelectField v-model="filters.designation" :label="$t('staff.designation')" :options="listOptions('designations')" @update:model-value="reload" />
                </div>
                <div class="vm-filter">
                    <SelectField v-model="filters.type" :label="$t('staff.type')" :options="typeOptions" @update:model-value="reload" />
                </div>
                <div v-if="whole" class="vm-filter">
                    <SelectField v-model="filters.compliance" :label="$t('staff.compliance.label')" :options="complianceOptions" @update:model-value="reload" />
                </div>
                <div v-if="whole" class="vm-filter">
                    <SelectField v-model="filters.status" :label="$t('staff.status')" :options="statusOptions" @update:model-value="reload" />
                </div>
            </template>
            <template #cell-name="{ row }">
                <div class="d-flex align-items-center gap-2">
                    <img v-if="row.photo?.url" :src="row.photo.url" alt="" class="vm-staff-thumb rounded">
                    <span>
                        <router-link :to="{ name: 'staff-member', params: { id: row.id } }">{{ row.name }}</router-link>
                        <span v-if="row.name_local" class="d-block small text-body-secondary">{{ row.name_local }}</span>
                    </span>
                </div>
            </template>
            <template #cell-designation="{ value }">{{ value ?? '—' }}</template>
            <template #cell-department="{ value }">{{ value ?? '—' }}</template>
            <template #cell-mobile="{ value }">
                <a v-if="value" :href="`tel:${value}`" class="text-nowrap">{{ formatMobile(value) }}</a>
                <template v-else>—</template>
            </template>
            <template #cell-staff_type="{ value }">{{ $t(`staff.types.${value}`) }}</template>
            <template #cell-status="{ value }">
                <span class="badge" :class="value === 'active' ? 'text-bg-success' : 'text-bg-secondary'">{{ $t(`staff.statuses.${value}`) }}</span>
            </template>
            <template #empty>
                <EmptyState icon="users" :title="filtered ? $t('staff.noMatch') : $t('staff.empty')" />
            </template>
        </DataTable>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchStaff, fetchStaffChoices } from '@/api/staff';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import SelectField from '@/components/form/SelectField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatMobile } from '../staff';

/**
 * Staff (decision 100): working staff by name, filtered by department, designation and type.
 * Those with the whole record also see employee numbers and relieved staff; the directory sees
 * names, designations and mobile numbers.
 */
export default {
    name: 'StaffListPage',
    components: { DataTable, EmptyState, ErrorState, PageHeader, SelectField },
    data() {
        return { choices: null, search: '', filters: { department: '', designation: '', type: '', compliance: '', status: 'active' }, rows: [], total: 0, page: 1, loading: false, error: null, timer: null };
    },
    computed: {
        whole() {
            return useSessionStore().can('staff.profile.view');
        },
        canAdd() {
            return useSessionStore().can('staff.profile.create');
        },
        filtered() {
            return !!this.search || !!this.filters.department || !!this.filters.designation || !!this.filters.type || !!this.filters.compliance;
        },
        columns() {
            return [
                ...(this.whole ? [{ key: 'employee_code', label: this.$t('staff.employeeCode') }] : []),
                { key: 'name', label: this.$t('staff.name'), required: true },
                { key: 'designation', label: this.$t('staff.designation') },
                { key: 'department', label: this.$t('staff.department') },
                { key: 'mobile', label: this.$t('staff.mobile') },
                { key: 'staff_type', label: this.$t('staff.type') },
                ...(this.whole ? [{ key: 'status', label: this.$t('staff.status') }] : []),
            ];
        },
        typeOptions() {
            return [{ value: '', label: this.$t('staff.any') }, ...['teaching', 'non_teaching'].map((t) => ({ value: t, label: this.$t(`staff.types.${t}`) }))];
        },
        /** Decision 101: who still needs police verification, or has a document expired or running out. */
        complianceOptions() {
            return [{ value: '', label: this.$t('staff.any') }, ...['police', 'documents'].map((c) => ({ value: c, label: this.$t(`staff.compliance.${c}`) }))];
        },
        statusOptions() {
            return [
                { value: 'active', label: this.$t('staff.statuses.active') },
                { value: 'relieved', label: this.$t('staff.statuses.relieved') },
                { value: 'all', label: this.$t('staff.any') },
            ];
        },
    },
    created() {
        this.start();
    },
    beforeUnmount() {
        clearTimeout(this.timer);
    },
    methods: {
        formatMobile,
        listOptions(list) {
            return [{ value: '', label: this.$t('staff.any') }, ...(this.choices?.[list] ?? []).map((i) => ({ value: i.id, label: i.name }))];
        },
        async start() {
            this.error = null;
            try {
                this.choices = await fetchStaffChoices();
                await this.load();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const params = Object.fromEntries(Object.entries({ ...this.filters, search: this.search, page: this.page }).filter(([, v]) => v !== ''));
                if (!this.whole) {
                    delete params.status;
                    delete params.compliance;
                }
                const result = await fetchStaff(params);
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

<style scoped>
.vm-staff-thumb {
    width: 2rem;
    height: 2.5rem;
    object-fit: cover;
}
</style>
