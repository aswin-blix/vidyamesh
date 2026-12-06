<template>
    <div>
        <PageHeader :title="$t('classSubjects.title')" :subtitle="$t('classSubjects.intro')">
            <template #actions>
                <RouterLink v-if="$route.query.from === 'setup'" :to="{ name: 'setup' }" class="btn btn-outline-secondary">{{ $t('setup.back') }}</RouterLink>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load(year)" />
        <EmptyState v-else-if="!years.length" icon="calendar" :title="$t('sections.noYears')" :text="$t('sections.noYearsHelp')" />
        <EmptyState v-else-if="!classes.length" icon="grid" :title="$t('classSubjects.noClasses')" :text="$t('sections.noClassesHelp')" />
        <template v-else>
            <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
                <div class="me-auto" style="min-width: 12rem">
                    <SelectField :model-value="year" :label="$t('sections.year')" :options="yearOptions" @update:model-value="load" />
                </div>
                <button v-if="canManage && !yearClosed" type="button" class="btn btn-outline-primary mb-3" :disabled="busy" @click="fillFromCbsePlan">{{ $t('classSubjects.cbsePlan') }}</button>
                <button v-if="canManage && !yearClosed && otherYears.length" type="button" class="btn btn-outline-primary mb-3" @click="startCopy">{{ $t('sections.copy') }}</button>
            </div>
            <p v-if="yearClosed" class="small text-body-secondary">{{ $t('classSubjects.closedYear') }}</p>
            <p v-if="!subjects.length && canManage" class="small text-body-secondary">{{ $t('classSubjects.noSubjects') }}</p>

            <section v-for="entry in entries" :key="entry.key" class="card mb-3" :aria-labelledby="`entry-${entry.key}`">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                        <h2 :id="`entry-${entry.key}`" class="h6 mb-0 me-auto">{{ entry.title }}</h2>
                        <button v-if="canManage && !yearClosed && subjects.length" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('structure.edit')}: ${entry.title}`" @click="startEdit(entry)">{{ $t('structure.edit') }}</button>
                    </div>
                    <p v-if="entry.stream" class="small text-body-secondary mb-2">{{ $t('classSubjects.streamNote', { class: entry.class.name }) }}</p>
                    <p v-if="!entry.subjects.length" class="small text-body-secondary mb-0">{{ $t('classSubjects.none') }}</p>
                    <ul v-else class="list-unstyled mb-0">
                        <li v-for="row in entry.subjects" :key="row.id" class="py-1">
                            {{ row.subject.name }}
                            <span v-if="row.elective_group" class="badge text-bg-light ms-1">{{ $t('classSubjects.choiceOf', { group: row.elective_group }) }}</span>
                            <span v-if="row.periods_per_week" class="small text-body-secondary ms-1">{{ $t('classSubjects.periods', { count: row.periods_per_week }, row.periods_per_week) }}</span>
                        </li>
                    </ul>
                </div>
            </section>
        </template>

        <AppDrawer :open="form !== null" :title="form ? $t('classSubjects.editTitle', { name: form.title, year: yearName }) : ''" @close="form = null">
            <form v-if="form" id="class-subjects-form" novalidate @submit.prevent="save">
                <p class="small text-body-secondary">{{ $t('classSubjects.editHelp') }}</p>
                <FormErrors :errors="errors" />
                <fieldset v-for="(row, index) in form.rows" :key="row.key" class="border rounded p-3 mb-3">
                    <legend class="float-none w-auto px-1 fs-6 mb-0">{{ $t('classSubjects.subjectNumber', { number: index + 1 }) }}</legend>
                    <SelectField v-model="row.subject_id" :label="$t('classSubjects.subject')" :options="subjectOptions" :placeholder="$t('classSubjects.chooseSubject')" :error="errors[`subjects.${index}.subject_id`]" required />
                    <TextField v-model="row.elective_group" :label="$t('classSubjects.group')" :hint="index === 0 ? $t('classSubjects.groupHint') : null" :maxlength="50" :error="errors[`subjects.${index}.elective_group`]" />
                    <TextField v-model="row.periods_per_week" :label="$t('classSubjects.periodsPerWeek')" type="number" inputmode="numeric" :error="errors[`subjects.${index}.periods_per_week`]" />
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="index === 0" @click="move(index, -1)">{{ $t('classSubjects.up') }}</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="index === form.rows.length - 1" @click="move(index, 1)">{{ $t('classSubjects.down') }}</button>
                        <button type="button" class="btn btn-outline-danger btn-sm" @click="form.rows.splice(index, 1)">{{ $t('classSubjects.remove', { number: index + 1 }) }}</button>
                    </div>
                </fieldset>
                <button type="button" class="btn btn-outline-primary btn-sm" @click="addRow">{{ $t('classSubjects.add') }}</button>
            </form>
            <template #footer>
                <button type="submit" form="class-subjects-form" class="btn btn-primary" :disabled="busy">{{ $t('structure.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="copy !== null" :title="$t('classSubjects.copyTitle', { year: yearName })" @close="copy = null">
            <form v-if="copy" id="copy-subjects-form" novalidate @submit.prevent="copySubjects">
                <p class="small text-body-secondary">{{ $t('classSubjects.copyHelp') }}</p>
                <FormErrors :errors="errors" />
                <SelectField v-model="copy.from" :label="$t('sections.copyFrom')" :options="otherYears" :error="errors.from" required />
            </form>
            <template #footer>
                <button type="submit" form="copy-subjects-form" class="btn btn-primary" :disabled="busy">{{ $t('sections.copy') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="copy = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { applyCbsePlan, copyClassSubjects, fetchClassSubjects, fetchStructureList, saveClassSubjects } from '@/api/structure';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { notifyError, notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

let nextKey = 0;
function subjectRow(row = null) {
    nextKey += 1;
    return { key: nextKey, subject_id: row?.subject.id ?? '', elective_group: row?.elective_group ?? '', periods_per_week: row?.periods_per_week ?? '' };
}

/**
 * Settings → Subjects of each class: what each class takes in a year (decision 85), in order.
 * A senior class has the subjects all its streams take, and each stream's own. Subjects
 * sharing a group are a choice: each student takes one of them.
 */
export default {
    name: 'ClassSubjectsPage',
    components: { AppDrawer, AppModal, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return { year: null, years: [], data: [], classes: [], streams: [], subjects: [], loading: true, error: null, form: null, copy: null, errors: {}, busy: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('school.structure.manage');
        },
        current() {
            return this.years.find((y) => y.id === this.year);
        },
        yearName() {
            return this.current?.name ?? '';
        },
        yearClosed() {
            return this.current?.status === 'closed';
        },
        yearOptions() {
            return this.years.map((y) => ({ value: y.id, label: y.is_current ? this.$t('sections.currentYear', { name: y.name }) : y.name }));
        },
        otherYears() {
            return this.years.filter((y) => y.id !== this.year).map((y) => ({ value: y.id, label: y.name }));
        },
        subjectOptions() {
            return this.subjects.map((s) => ({ value: s.id, label: s.name }));
        },
        /** Every class, and each stream of the senior classes, with what it takes this year. */
        entries() {
            const found = (classId, streamId) => this.data.find((e) => e.class.id === classId && (e.stream?.id ?? null) === streamId);
            return this.classes.flatMap((c) => {
                const streams = c.stage === 'senior_secondary' ? this.streams : [];
                return [null, ...streams].map((stream) => ({
                    key: `${c.id}-${stream?.id ?? ''}`,
                    class: c,
                    stream,
                    title: stream ? `${c.name} ${stream.name}` : c.name,
                    subjects: found(c.id, stream?.id ?? null)?.subjects ?? [],
                }));
            });
        },
    },
    created() {
        this.load(null);
    },
    methods: {
        async load(year) {
            this.loading = true;
            this.error = null;
            try {
                const [result, classes, streams, subjects] = await Promise.all([
                    fetchClassSubjects(year),
                    ...['classes', 'streams', 'subjects'].map((list) => fetchStructureList(list)),
                ]);
                this.data = result.data;
                this.year = result.meta.year;
                this.years = result.meta.years;
                [this.classes, this.streams, this.subjects] = [classes, streams, subjects].map((r) => r.data.filter((i) => !i.archived));
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startEdit(entry) {
            this.errors = {};
            const rows = entry.subjects.map(subjectRow);
            this.form = { classId: entry.class.id, streamId: entry.stream?.id ?? null, title: entry.title, rows: rows.length ? rows : [subjectRow()] };
        },
        addRow() {
            this.form.rows.push(subjectRow());
        },
        move(index, by) {
            const rows = this.form.rows;
            [rows[index], rows[index + by]] = [rows[index + by], rows[index]];
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { form } = this;
            try {
                await saveClassSubjects(this.year, {
                    school_class_id: form.classId,
                    stream_id: form.streamId,
                    subjects: form.rows.filter((r) => r.subject_id).map((r) => ({
                        subject_id: r.subject_id,
                        elective_group: r.elective_group || null,
                        periods_per_week: r.periods_per_week === '' ? null : r.periods_per_week,
                    })),
                });
                notifySuccess(this.$t('classSubjects.saved', { name: form.title }));
                this.form = null;
                await this.load(this.year);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        /** The ready-made CBSE plan for each class without a list this year (decision 93). */
        async fillFromCbsePlan() {
            const sure = await confirmAction({
                title: this.$t('classSubjects.cbsePlanTitle', { year: this.yearName }),
                message: this.$t('classSubjects.cbsePlanMessage'),
                confirmLabel: this.$t('classSubjects.cbsePlanConfirm'),
            });
            if (!sure) return;
            this.busy = true;
            try {
                const result = await applyCbsePlan(this.year);
                notifySuccess(this.$t('classSubjects.cbsePlanDone', { lists: result.lists, skipped: result.skipped, subjects: result.subjects }));
                await this.load(this.year);
            } catch (error) {
                notifyError(Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startCopy() {
            this.errors = {};
            this.copy = { from: this.otherYears[0]?.value ?? '' };
        },
        async copySubjects() {
            this.busy = true;
            this.errors = {};
            try {
                const result = await copyClassSubjects(this.year, this.copy.from);
                this.copy = null;
                notifySuccess(this.$t('classSubjects.copied', { added: result.added, skipped: result.skipped }));
                await this.load(this.year);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
