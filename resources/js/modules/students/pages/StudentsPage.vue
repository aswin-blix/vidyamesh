<template>
    <div>
        <PageHeader :title="$t('students.title')" :subtitle="$t('students.intro')">
            <template #actions>
                <button v-if="canExport && year" type="button" class="btn btn-outline-secondary" :disabled="!total" @click="exportOpen = true">{{ $t('students.export.button') }}</button>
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
                    <input id="student-search" v-model="search" type="search" class="form-control" :placeholder="whole ? $t('students.searchHintIds') : $t('students.searchHint')" @input="searchSoon">
                </div>
                <template v-if="whole">
                    <div v-for="filter in detailFilters" :key="filter.key" class="vm-filter">
                        <SelectField v-model="filters[filter.key]" :label="filter.label" :options="filter.options" @update:model-value="reload" />
                    </div>
                    <div v-if="filtered" class="vm-filter align-self-end">
                        <button type="button" class="btn btn-link" @click="clearFilters">{{ $t('students.list.clear') }}</button>
                    </div>
                </template>
            </template>
            <template #cell-name="{ row }">
                <router-link :to="{ name: 'student', params: { id: row.id } }">{{ row.name }}</router-link>
                <span v-if="row.name_local" class="d-block small text-body-secondary">{{ row.name_local }}</span>
            </template>
            <template #cell-roll_no="{ value }">{{ value ?? '—' }}</template>
            <template #cell-gender="{ value }">{{ $t(`students.genders.${value}`) }}</template>
            <template #cell-date_of_birth="{ value }">{{ formatDate(value) }}</template>
            <template #empty>
                <EmptyState icon="users" :title="search || section || filtered ? $t('students.noMatch') : $t('students.empty', { year: yearName })" />
            </template>
        </DataTable>

        <AppModal :open="exportOpen" :title="$t('students.export.title', { count: total })" @close="exportOpen = false">
            <fieldset>
                <legend class="form-label fs-6">{{ $t('students.export.format') }}</legend>
                <div v-for="option in ['xlsx', 'csv']" :key="option" class="form-check">
                    <input :id="`export-${option}`" v-model="exportFormat" class="form-check-input" type="radio" :value="option">
                    <label :for="`export-${option}`" class="form-check-label">{{ $t(`students.export.formats.${option}`) }}</label>
                </div>
            </fieldset>
            <p class="small text-body-secondary mt-3 mb-0">{{ $t('students.export.note') }}</p>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="exportOpen = false">{{ $t('common.cancel') }}</button>
                <button type="button" class="btn btn-primary" :disabled="exporting" @click="download">{{ $t('students.export.download') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { exportStudents, fetchStudentChoices, fetchStudents } from '@/api/students';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import SelectField from '@/components/form/SelectField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { saveDownload } from '@/utils/download';
import { formatDate } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import { CATEGORIES, GENDERS } from '../students';

const NO_FILTERS = { gender: '', category: '', house: '', only: '', missing: '' };

/** An error answered to a file request comes as a Blob; read its message. */
async function blobMessage(error) {
    const data = error?.response?.data;
    if (!(data instanceof Blob)) return null;
    try {
        const body = JSON.parse(await data.text());
        return Object.values(body.errors ?? {})[0]?.[0] ?? body.message ?? null;
    } catch {
        return null;
    }
}

/**
 * Students: one academic year's students by class, section and name (decision 90), the current
 * year first. Class and section are always those of the year shown. Those who see the whole
 * profile also filter by its details and export the list (decision 97); the basic view finds
 * students by name, class and admission number.
 */
export default {
    name: 'StudentsPage',
    components: { AppModal, DataTable, EmptyState, ErrorState, LoadingState, PageHeader, SelectField },
    data() {
        return {
            choices: null, year: '', section: '', search: '', filters: { ...NO_FILTERS }, rows: [], total: 0, page: 1, loading: false, error: null, timer: null,
            exportOpen: false, exportFormat: 'xlsx', exporting: false,
        };
    },
    computed: {
        whole() {
            return useSessionStore().can('students.profile.view');
        },
        canExport() {
            const session = useSessionStore();
            return session.can('students.profile.view') && session.can('data.export.personal');
        },
        filtered() {
            return Object.values(this.filters).some(Boolean);
        },
        detailFilters() {
            const any = { value: '', label: this.$t('students.list.any') };
            const of = (group, values) => [any, ...values.map((v) => ({ value: v, label: this.$t(`students.${group}.${v}`) }))];
            return [
                { key: 'gender', label: this.$t('students.gender'), options: of('genders', GENDERS) },
                { key: 'category', label: this.$t('students.category'), options: of('categories', CATEGORIES) },
                { key: 'house', label: this.$t('students.list.house'), options: [any, ...(this.choices?.houses ?? []).map((h) => ({ value: h.id, label: h.name }))] },
                { key: 'only', label: this.$t('students.list.only'), options: of('list.onlyOptions', ['rte', 'cwsn', 'new']) },
                { key: 'missing', label: this.$t('students.list.missing'), options: of('list.missingOptions', ['aadhaar', 'apaar', 'pen', 'state_student_id', 'photo', 'blood_group']) },
            ];
        },
        params() {
            const filters = this.whole ? Object.fromEntries(Object.entries(this.filters).filter(([, v]) => v)) : {};
            return { year: this.year, section: this.section || undefined, search: this.search || undefined, ...filters };
        },
        canAdmit() {
            return useSessionStore().can('students.profile.create');
        },
        columns() {
            const columns = [
                { key: 'admission_no', label: this.$t('students.admissionNo') },
                { key: 'name', label: this.$t('students.name'), required: true },
                { key: 'section', label: this.$t('students.section') },
                { key: 'roll_no', label: this.$t('classLists.roll'), align: 'end' },
                { key: 'gender', label: this.$t('students.gender') },
            ];
            return this.whole ? [...columns, { key: 'date_of_birth', label: this.$t('students.dateOfBirth') }] : columns;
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
                const result = await fetchStudents({ ...this.params, page: this.page });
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
        clearFilters() {
            this.filters = { ...NO_FILTERS };
            this.reload();
        },
        async download() {
            this.exporting = true;
            try {
                saveDownload(await exportStudents(this.params, this.exportFormat), `students.${this.exportFormat}`);
                notifySuccess(this.$t('students.export.done', { count: this.total }));
                this.exportOpen = false;
            } catch (error) {
                notifyError((await blobMessage(error)) || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.exporting = false;
            }
        },
        searchSoon() {
            clearTimeout(this.timer);
            this.timer = setTimeout(this.reload, 300);
        },
    },
};
</script>
