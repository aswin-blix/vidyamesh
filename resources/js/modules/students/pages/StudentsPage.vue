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
            :selectable="canEdit"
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
            <template #bulk-actions="{ selected, clear }">
                <button type="button" class="btn btn-sm btn-outline-primary" @click="startBulk(selected, clear)">{{ $t('students.bulk.button') }}</button>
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

        <AppModal :open="!!bulk" :title="bulk ? $t('students.bulk.title', { count: bulk.students.length }) : ''" @close="bulk = null">
            <template v-if="bulk">
                <SelectField v-model="bulk.field" :label="$t('students.bulk.field')" :options="bulkFieldOptions" :placeholder="$t('students.choose')" :error="bulk.errors.field" required @update:model-value="bulk.value = ''" />
                <template v-if="bulkField">
                    <SelectField v-if="bulkField.options" v-model="bulk.value" :label="$t('students.bulk.value')" :options="bulkField.options" :error="bulk.errors.value" />
                    <DateField v-else-if="bulkField.kind === 'date'" v-model="bulk.value" :label="$t('students.bulk.value')" :error="bulk.errors.value" />
                    <TextField v-else v-model="bulk.value" :label="$t('students.bulk.value')" :maxlength="bulkField.max ?? 200" :error="bulk.errors.value" />
                </template>
                <p class="small text-body-secondary mb-0">{{ $t('students.bulk.note') }}</p>
                <div v-if="bulk.errors.students" class="text-danger small mt-2" role="alert">{{ bulk.errors.students }}</div>
            </template>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="bulk = null">{{ $t('common.cancel') }}</button>
                <button type="button" class="btn btn-primary" :disabled="!bulk?.field || bulking" @click="applyBulk">{{ $t('students.bulk.apply') }}</button>
            </template>
        </AppModal>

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
import { fetchCustomFields } from '@/api/customFields';
import { bulkUpdateStudents, exportStudents, fetchStudentChoices, fetchStudents } from '@/api/students';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { saveDownload } from '@/utils/download';
import { formatDate } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import { CATEGORIES, GENDERS, RELIGIONS } from '../students';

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
    components: { AppModal, DataTable, DateField, EmptyState, ErrorState, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return {
            choices: null, year: '', section: '', search: '', filters: { ...NO_FILTERS }, rows: [], total: 0, page: 1, loading: false, error: null, timer: null,
            exportOpen: false, exportFormat: 'xlsx', exporting: false, customFields: [], bulk: null, bulking: false,
        };
    },
    computed: {
        /** The whole profile: of every student, or of those a teacher teaches (decision 103). */
        whole() {
            return useSessionStore().can(['students.profile.view', 'students.own.view']);
        },
        canEdit() {
            return useSessionStore().can('students.profile.edit');
        },
        /**
         * What may be set for several students at once (decision 98): never name, date of birth or
         * category, which need approval. Each with how its value is chosen.
         */
        bulkFields() {
            const session = useSessionStore();
            const yesNo = [{ value: 'yes', label: this.$t('students.yes') }, { value: 'no', label: this.$t('students.no') }];
            const fields = [];
            if (session.can('students.enrollment.edit') && this.current?.open) {
                fields.push({ key: 'house', label: this.$t('students.list.house'), options: [{ value: '', label: this.$t('students.bulk.noHouse') }, ...(this.choices?.houses ?? []).map((h) => ({ value: h.id, label: h.name }))] });
            }
            fields.push(
                { key: 'mother_tongue', label: this.$t('students.motherTongue'), max: 40 },
                { key: 'nationality', label: this.$t('students.nationality'), max: 40 },
                { key: 'religion', label: this.$t('students.religion'), options: [{ value: '', label: this.$t('students.notGiven') }, ...RELIGIONS.map((r) => ({ value: r, label: this.$t(`students.religions.${r}`) }))] },
                ...['is_rte', 'is_minority', 'is_bpl'].map((f) => ({ key: f, label: this.$t(`students.flags.${f}`), options: yesNo, flag: true })),
            );
            const sensitive = session.can('students.sensitive_field.view');
            this.customFields.filter((f) => !['file', 'multi_choice'].includes(f.type) && (!f.is_sensitive || sensitive)).forEach((f) => {
                const options = f.type === 'choice' ? [{ value: '', label: this.$t('students.notGiven') }, ...f.options.map((o) => ({ value: o.value, label: o.label }))]
                    : f.type === 'yes_no' ? yesNo : null;
                fields.push({ key: `custom:${f.key}`, label: f.label, options, flag: f.type === 'yes_no', kind: f.type });
            });
            return fields;
        },
        bulkFieldOptions() {
            return this.bulkFields.map((f) => ({ value: f.key, label: f.label }));
        },
        bulkField() {
            return this.bulkFields.find((f) => f.key === this.bulk?.field) ?? null;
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
                { key: 'only', label: this.$t('students.list.only'), options: of('list.onlyOptions', ['rte', 'cwsn', 'new', 'left']) },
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
                const editing = useSessionStore().can('students.profile.edit');
                [this.choices, this.customFields] = await Promise.all([fetchStudentChoices(), editing ? fetchCustomFields('student') : Promise.resolve([])]);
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
        startBulk(selected, clear) {
            this.bulk = { students: [...selected], field: '', value: '', errors: {}, clear };
        },
        async applyBulk() {
            const field = this.bulkField;
            let value = this.bulk.value === '' ? null : this.bulk.value;
            if (field.flag) value = value === 'yes' ? true : value === 'no' ? false : null;
            this.bulking = true;
            this.bulk.errors = {};
            try {
                const result = await bulkUpdateStudents({ year: this.year, students: this.bulk.students, field: field.key, value });
                notifySuccess(this.$t('students.bulk.done', { field: field.label, changed: result.changed, count: result.chosen }));
                this.bulk.clear();
                this.bulk = null;
                await this.load();
            } catch (error) {
                const errors = error?.response?.data?.errors;
                if (errors) this.bulk.errors = Object.fromEntries(Object.entries(errors).map(([k, v]) => [k.startsWith('students') ? 'students' : k, v[0]]));
                else notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.bulking = false;
            }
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
