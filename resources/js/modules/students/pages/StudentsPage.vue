<template>
    <div>
        <PageHeader :title="$t('students.title')" :subtitle="$t('students.intro')">
            <template #actions>
                <router-link v-if="canAdmit && openYears.length" :to="{ name: 'student-admit' }" class="btn btn-primary">{{ $t('students.admit') }}</router-link>
            </template>
        </PageHeader>

        <LoadingState v-if="!choices && !error" :rows="6" />
        <ErrorState v-else-if="!choices" :message="error" @retry="start" />
        <EmptyState v-else-if="!choices.years.length" icon="calendar" :title="$t('sections.noYears')" :text="$t('students.noYearsHelp')" />
        <DataTable
            v-else
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="page"
            :per-page="50"
            :loading="loading"
            :error="error"
            :caption="$t('students.caption', { year: yearName })"
            storage-key="students.list"
            @update:page="(p) => { page = p; load(); }"
            @retry="load"
        >
            <template #filters>
                <div class="vm-filter">
                    <SelectField v-model="year" :label="$t('sections.year')" :options="yearOptions" @update:model-value="changeYear" />
                </div>
                <div class="vm-filter">
                    <SelectField v-model="section" :label="$t('students.section')" :options="sectionOptions" @update:model-value="reload" />
                </div>
                <div class="vm-filter">
                    <label for="student-search" class="form-label">{{ $t('students.search') }}</label>
                    <input id="student-search" v-model="search" type="search" class="form-control" :placeholder="$t('students.searchHint')" @input="searchSoon">
                </div>
            </template>
            <template #cell-name="{ row }">
                <router-link :to="{ name: 'student', params: { id: row.id } }">{{ row.name }}</router-link>
                <span v-if="row.name_local" class="d-block small text-body-secondary">{{ row.name_local }}</span>
            </template>
            <template #cell-roll_no="{ value }">{{ value ?? '—' }}</template>
            <template #cell-gender="{ value }">{{ $t(`students.genders.${value}`) }}</template>
            <template #cell-date_of_birth="{ value }">{{ formatDate(value) }}</template>
            <template #empty>
                <EmptyState icon="users" :title="search || section ? $t('students.noMatch') : $t('students.empty', { year: yearName })" />
            </template>
        </DataTable>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchStudentChoices, fetchStudents } from '@/api/students';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import SelectField from '@/components/form/SelectField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate } from '@/utils/format';

/**
 * Students: one academic year's students by class, section and name (decision 90), the current
 * year first. Class and section are always those of the year shown.
 */
export default {
    name: 'StudentsPage',
    components: { DataTable, EmptyState, ErrorState, LoadingState, PageHeader, SelectField },
    data() {
        return { choices: null, year: '', section: '', search: '', rows: [], total: 0, page: 1, loading: false, error: null, timer: null };
    },
    computed: {
        canAdmit() {
            return useSessionStore().can('students.profile.create');
        },
        columns() {
            return [
                { key: 'admission_no', label: this.$t('students.admissionNo') },
                { key: 'name', label: this.$t('students.name'), required: true },
                { key: 'section', label: this.$t('students.section') },
                { key: 'roll_no', label: this.$t('classLists.roll'), align: 'end' },
                { key: 'gender', label: this.$t('students.gender') },
                { key: 'date_of_birth', label: this.$t('students.dateOfBirth') },
            ];
        },
        current() {
            return this.choices?.years.find((y) => y.id === this.year);
        },
        yearName() {
            return this.current?.name ?? '';
        },
        openYears() {
            return this.choices?.years.filter((y) => y.open) ?? [];
        },
        yearOptions() {
            return (this.choices?.years ?? []).map((y) => ({ value: y.id, label: y.is_current ? this.$t('sections.currentYear', { name: y.name }) : y.name }));
        },
        sectionOptions() {
            return [{ value: '', label: this.$t('students.allSections') }, ...(this.current?.sections ?? []).map((s) => ({ value: s.id, label: s.label }))];
        },
    },
    created() {
        this.start();
    },
    beforeUnmount() {
        clearTimeout(this.timer);
    },
    methods: {
        formatDate,
        async start() {
            this.error = null;
            try {
                this.choices = await fetchStudentChoices();
                const current = this.choices.years.find((y) => y.is_current) ?? this.choices.years[0];
                this.year = current?.id ?? '';
                if (this.year) await this.load();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchStudents({ year: this.year, section: this.section || undefined, search: this.search || undefined, page: this.page });
                this.rows = result.data;
                this.total = result.meta.total;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        changeYear() {
            this.section = '';
            this.reload();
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
