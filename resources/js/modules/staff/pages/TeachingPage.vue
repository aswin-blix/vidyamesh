<template>
    <div>
        <PageHeader :title="$t('staff.teaching.title')" :subtitle="$t('staff.teaching.intro')">
            <template v-if="data && canManage && data.year.open && otherYears.length" #actions>
                <button type="button" class="btn btn-outline-primary" @click="copying = { from: otherYears[0].value }">{{ $t('staff.teaching.copy') }}</button>
            </template>
        </PageHeader>

        <LoadingState v-if="!data && !error" :rows="6" />
        <ErrorState v-else-if="!data && error" :message="error" @retry="load()" />
        <EmptyState v-else-if="data === null" icon="calendar" :title="$t('sections.noYears')" />
        <template v-else>
            <div class="vm-filter mb-3">
                <SelectField v-model="year" :label="$t('sections.year')" :options="yearOptions" @update:model-value="load(year)" />
            </div>
            <p v-if="!data.year.open" class="alert alert-secondary">{{ $t('staff.teaching.closed', { year: data.year.name }) }}</p>

            <AppTabs v-model="tab" :tabs="tabs">
                <template #sections>
                    <EmptyState v-if="!data.sections.length" icon="layers" :title="$t('staff.teaching.noSections')" />
                    <div v-else class="list-group">
                        <details v-for="section in data.sections" :key="section.id" class="list-group-item" :open="openId === section.id" @toggle="(e) => toggle(section, e)">
                            <summary class="d-flex flex-wrap align-items-center gap-2">
                                <span class="fw-semibold me-auto">{{ section.label }}</span>
                                <span class="small">{{ section.class_teacher ? $t('staff.teaching.classTeacherIs', { name: section.class_teacher.name }) : $t('staff.teaching.noClassTeacher') }}</span>
                                <span class="badge" :class="covered(section) === section.subjects.length ? 'text-bg-success' : 'text-bg-light border'">
                                    {{ $t('staff.teaching.covered', { done: covered(section), total: section.subjects.length }) }}
                                </span>
                            </summary>
                            <form v-if="openId === section.id && draft" class="mt-3" novalidate @submit.prevent="saveSection(section)">
                                <FormErrors :errors="errors" />
                                <SelectField v-model="draft.classTeacher" :label="$t('staff.teaching.classTeacher')" :options="teacherOptions" :disabled="!editable" />
                                <p v-if="!section.subjects.length" class="small text-body-secondary">{{ $t('staff.teaching.noSubjects') }}</p>
                                <div class="row">
                                    <div v-for="subject in section.subjects" :key="subject.id" class="col-md-6">
                                        <SelectField v-model="draft.subjects[subject.id]" :label="subjectLabel(subject)" :options="teacherOptions" :disabled="!editable" />
                                    </div>
                                </div>
                                <button v-if="editable" type="submit" class="btn btn-primary" :disabled="busy">{{ $t('staff.save') }}</button>
                            </form>
                        </details>
                    </div>
                </template>

                <template #batches>
                    <EmptyState v-if="!data.batches.length" icon="layers" :title="$t('staff.teaching.noBatches')" />
                    <table v-else class="table vm-table align-middle">
                        <caption class="visually-hidden">{{ $t('staff.teaching.tabs.batches') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('staff.teaching.batch') }}</th>
                                <th scope="col">{{ $t('staff.teaching.teacher') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="batch in data.batches" :key="batch.id">
                                <td>{{ batch.name }}<span v-if="batch.subject" class="d-block small text-body-secondary">{{ batch.subject }}</span></td>
                                <td>
                                    <label :for="`batch-${batch.id}`" class="visually-hidden">{{ $t('staff.teaching.teacherOf', { name: batch.name }) }}</label>
                                    <select :id="`batch-${batch.id}`" class="form-select" :value="batch.teacher?.id ?? ''" :disabled="!editable || busy" @change="saveBatch(batch, $event.target.value)">
                                        <option v-for="option in teacherOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                                    </select>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </template>

                <template #workload>
                    <LoadingState v-if="!workload" :rows="4" />
                    <table v-else class="table vm-table">
                        <caption class="visually-hidden">{{ $t('staff.teaching.tabs.workload') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('staff.teaching.teacher') }}</th>
                                <th scope="col">{{ $t('staff.teaching.classTeacher') }}</th>
                                <th scope="col">{{ $t('staff.teaching.subjects') }}</th>
                                <th scope="col" class="text-end">{{ $t('staff.teaching.periods') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in workload" :key="row.staff.id">
                                <td><router-link :to="{ name: 'staff-member', params: { id: row.staff.id } }">{{ row.staff.name }}</router-link><span v-if="row.staff.designation" class="d-block small text-body-secondary">{{ row.staff.designation }}</span></td>
                                <td>{{ row.class_teacher_of.join(', ') || '—' }}</td>
                                <td>
                                    <span v-if="!row.subjects.length && !row.batches.length" class="text-body-secondary">{{ $t('staff.teaching.nothingYet') }}</span>
                                    <span v-for="(s, i) in row.subjects" :key="i" class="d-block small">{{ s.subject }} · {{ s.section }}</span>
                                    <span v-for="b in row.batches" :key="b" class="d-block small">{{ $t('staff.teaching.batchShown', { name: b }) }}</span>
                                </td>
                                <td class="text-end">{{ row.periods }}{{ row.periods_unknown ? '+' : '' }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="workload?.some((r) => r.periods_unknown)" class="small text-body-secondary">{{ $t('staff.teaching.periodsNote') }}</p>
                </template>
            </AppTabs>
        </template>

        <AppModal :open="!!copying" :title="$t('staff.teaching.copyTitle', { year: data?.year.name })" @close="copying = null">
            <template v-if="copying">
                <p class="small text-body-secondary">{{ $t('staff.teaching.copyHelp') }}</p>
                <SelectField v-model="copying.from" :label="$t('staff.teaching.copyFrom')" :options="otherYears" />
            </template>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="copying = null">{{ $t('common.cancel') }}</button>
                <button type="button" class="btn btn-primary" :disabled="busy" @click="copy">{{ $t('staff.teaching.copyButton') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { copyTeaching, fetchTeaching, fetchWorkload, saveBatchTeacher, saveSectionTeaching } from '@/api/staff';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import AppTabs from '@/components/layout/AppTabs.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { notifyError, notifySuccess } from '@/utils/notify';

/**
 * Class teachers and subjects (decision 102): each section's class teacher and the teachers of
 * its subjects, each batch's teacher, and each teacher's load in the year. A change keeps who
 * taught before; nothing in a closed year changes.
 */
export default {
    name: 'TeachingPage',
    components: { AppModal, AppTabs, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField },
    data() {
        return { data: undefined, workload: null, year: '', tab: 'sections', openId: null, draft: null, errors: {}, busy: false, error: null, copying: null };
    },
    computed: {
        canManage() {
            return useSessionStore().can('staff.allocation.manage');
        },
        editable() {
            return this.canManage && this.data?.year.open;
        },
        tabs() {
            return ['sections', 'batches', 'workload'].map((key) => ({ key, label: this.$t(`staff.teaching.tabs.${key}`) }));
        },
        yearOptions() {
            return (this.data?.years ?? []).map((y) => ({ value: y.id, label: y.is_current ? this.$t('sections.currentYear', { name: y.name }) : y.name }));
        },
        otherYears() {
            return (this.data?.years ?? []).filter((y) => y.id !== this.data.year.id).map((y) => ({ value: y.id, label: y.name }));
        },
        teacherOptions() {
            return [{ value: '', label: this.$t('staff.nobody') }, ...(this.data?.teachers ?? []).map((t) => ({ value: t.id, label: t.designation ? `${t.name} (${t.designation})` : t.name }))];
        },
    },
    watch: {
        tab(tab) {
            if (tab === 'workload') this.loadWorkload();
        },
    },
    created() {
        this.load();
    },
    methods: {
        async load(year = null) {
            this.error = null;
            this.openId = null;
            this.workload = null;
            try {
                this.data = await fetchTeaching(year);
                this.year = this.data?.year.id ?? '';
                if (this.tab === 'workload') this.loadWorkload();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        async loadWorkload() {
            try {
                this.workload = await fetchWorkload(this.year);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            }
        },
        covered(section) {
            return section.subjects.filter((s) => s.teacher).length;
        },
        subjectLabel(subject) {
            const parts = [subject.name, subject.group, subject.periods ? this.$t('staff.teaching.perWeek', { count: subject.periods }) : null];
            return parts.filter(Boolean).join(' · ');
        },
        toggle(section, event) {
            if (event.target.open) {
                this.openId = section.id;
                this.errors = {};
                this.draft = {
                    classTeacher: section.class_teacher?.id ?? '',
                    subjects: Object.fromEntries(section.subjects.map((s) => [s.id, s.teacher?.id ?? ''])),
                };
            } else if (this.openId === section.id) {
                this.openId = null;
            }
        },
        async saveSection(section) {
            this.busy = true;
            this.errors = {};
            const blank = (v) => (v === '' ? null : v);
            try {
                this.data = await saveSectionTeaching(section.id, {
                    classTeacher: blank(this.draft.classTeacher),
                    subjects: Object.fromEntries(Object.entries(this.draft.subjects).map(([k, v]) => [k, blank(v)])),
                });
                notifySuccess(this.$t('staff.teaching.saved', { section: section.label }));
                this.openId = null;
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([k, m]) => [k, m[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
        async saveBatch(batch, teacher) {
            this.busy = true;
            try {
                this.data = await saveBatchTeacher(batch.id, teacher || null);
                notifySuccess(this.$t('staff.teaching.batchSaved', { name: batch.name }));
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async copy() {
            this.busy = true;
            try {
                const result = await copyTeaching(this.copying.from, this.data.year.id);
                this.data = result.data;
                notifySuccess(this.$t('staff.teaching.copied', { count: result.meta.given }, result.meta.given));
                this.copying = null;
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
