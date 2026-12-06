<template>
    <section class="card mb-3" aria-labelledby="student-this-year">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                <h2 id="student-this-year" class="h5 mb-0 me-auto">{{ enrollment ? $t('classLists.yearTitle', { year: enrollment.year.name }) : $t('classLists.yearTitleLoading') }}</h2>
                <template v-if="canChange">
                    <button type="button" class="btn btn-outline-primary btn-sm" @click="startChange">{{ $t('classLists.change') }}</button>
                    <button v-if="meta.sections.length" type="button" class="btn btn-outline-primary btn-sm" @click="startMove">{{ $t('classLists.move') }}</button>
                </template>
            </div>
            <LoadingState v-if="!enrollment && !error" :rows="3" />
            <ErrorState v-else-if="!enrollment" :message="error" @retry="load" />
            <template v-else>
                <dl class="row mb-3">
                    <dt class="col-sm-4">{{ $t('students.section') }}</dt>
                    <dd class="col-sm-8">{{ enrollment.section.label }}</dd>
                    <dt class="col-sm-4">{{ $t('classLists.roll') }}</dt>
                    <dd class="col-sm-8">{{ enrollment.roll_no ?? '—' }}</dd>
                    <dt class="col-sm-4">{{ $t('classLists.house') }}</dt>
                    <dd class="col-sm-8">{{ enrollment.house?.name ?? '—' }}</dd>
                    <dt class="col-sm-4">{{ $t('classLists.subjects') }}</dt>
                    <dd class="col-sm-8">
                        <span v-if="!subjectNames.length" class="text-body-secondary">{{ $t('classLists.noSubjects') }}</span>
                        <template v-else>{{ subjectNames.join(', ') }}</template>
                        <span v-for="group in enrollment.groups.filter((g) => !g.chosen)" :key="group.key" class="badge text-bg-warning ms-1">{{ $t('classLists.toChoose', { group: group.name }) }}</span>
                    </dd>
                    <dt class="col-sm-4">{{ $t('classLists.batches') }}</dt>
                    <dd class="col-sm-8">{{ enrollment.batches.map((b) => b.name).join(', ') || '—' }}</dd>
                </dl>

                <h3 class="h6">{{ $t('classLists.history') }}</h3>
                <p v-if="!enrollment.history.length" class="small text-body-secondary mb-0">{{ $t('classLists.noHistory') }}</p>
                <div v-else class="table-responsive">
                    <table class="table table-sm vm-table mb-0">
                        <caption class="visually-hidden">{{ $t('classLists.history') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('classLists.from') }}</th>
                                <th scope="col">{{ $t('classLists.whatChanged') }}</th>
                                <th scope="col">{{ $t('classLists.reason') }}</th>
                                <th scope="col">{{ $t('classLists.by') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(event, index) in enrollment.history" :key="index">
                                <td class="text-nowrap">{{ formatDate(event.effective_on) }}</td>
                                <td>{{ describe(event) }}</td>
                                <td>{{ event.reason || '—' }}</td>
                                <td>{{ event.by || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>

        <AppDrawer :open="form !== null" :title="$t('classLists.changeTitle', { name: studentName })" @close="form = null">
            <form v-if="form" id="enrollment-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <TextField v-model="form.roll_no" :label="$t('classLists.roll')" type="number" inputmode="numeric" :hint="$t('classLists.rollHint')" :error="errors.roll_no" />
                <SelectField v-model="form.house" :label="$t('classLists.house')" :options="houseOptions" :error="errors.house" />
                <SelectField
                    v-for="group in meta.choices"
                    :key="group.key"
                    v-model="form.choices[group.key]"
                    :label="group.name"
                    :options="[{ value: '', label: $t('classLists.notChosen') }, ...group.subjects.map((s) => ({ value: s.id, label: s.name }))]"
                    :error="errors[`choices.${group.key}`]"
                />
                <fieldset v-if="meta.batches.length">
                    <legend class="form-label">{{ $t('classLists.batches') }}</legend>
                    <div v-for="batch in meta.batches" :key="batch.id" class="form-check">
                        <input :id="`batch-${batch.id}`" v-model="form.batches" class="form-check-input" type="checkbox" :value="batch.id">
                        <label class="form-check-label" :for="`batch-${batch.id}`">
                            {{ batch.name }}<span v-if="batch.subject" class="small text-body-secondary"> · {{ batch.subject }}</span>
                        </label>
                    </div>
                    <p class="form-text">{{ $t('classLists.batchesHint') }}</p>
                </fieldset>
            </form>
            <template #footer>
                <button type="submit" form="enrollment-form" class="btn btn-primary" :disabled="busy">{{ $t('students.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="move !== null" :title="$t('classLists.moveTitle', { name: studentName })" @close="move = null">
            <form v-if="move" id="move-form" novalidate @submit.prevent="saveMove">
                <p class="small text-body-secondary">{{ $t('classLists.moveHelp') }}</p>
                <FormErrors :errors="errors" />
                <SelectField v-model="move.section" :label="$t('classLists.moveTo')" :options="meta.sections.map((s) => ({ value: s.id, label: s.label }))" :placeholder="$t('classLists.chooseSection')" :error="errors.section" required />
                <DateField v-model="move.effective_on" :label="$t('classLists.movedOn')" :min="enrollment.year.starts_on" :max="enrollment.year.ends_on" :error="errors.effective_on" required />
                <TextField v-model="move.reason" :label="$t('classLists.reason')" :maxlength="300" :error="errors.reason" required />
            </form>
            <template #footer>
                <button type="submit" form="move-form" class="btn btn-primary" :disabled="busy">{{ $t('classLists.moveConfirm') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="move = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </section>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchEnrollment, moveEnrollment, updateEnrollment } from '@/api/students';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate, todayIso } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * A student's year on their page (decision 92): section, roll number, house, subjects and batches,
 * with Change and Move to another section, and the history of changes.
 */
export default {
    name: 'EnrollmentCard',
    components: { AppDrawer, DateField, ErrorState, FormErrors, LoadingState, SelectField, TextField },
    props: {
        enrollmentId: { type: String, required: true },
        studentName: { type: String, required: true },
    },
    emits: ['moved'],
    data() {
        return { enrollment: null, meta: { houses: [], choices: [], batches: [], sections: [] }, error: null, errors: {}, form: null, move: null, busy: false };
    },
    computed: {
        canChange() {
            return useSessionStore().can('students.enrollment.edit') && this.enrollment?.year.open && this.enrollment.status === 'enrolled';
        },
        subjectNames() {
            const e = this.enrollment;
            return [...e.subjects.map((s) => s.name), ...e.groups.filter((g) => g.chosen).map((g) => g.chosen.name)];
        },
        houseOptions() {
            return [{ value: '', label: this.$t('classLists.noHouse') }, ...this.meta.houses.map((h) => ({ value: h.id, label: h.name }))];
        },
    },
    watch: {
        enrollmentId() {
            this.load();
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        async load() {
            this.error = null;
            try {
                this.show(await fetchEnrollment(this.enrollmentId));
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        show(result) {
            this.enrollment = result.data;
            this.meta = result.meta;
        },
        describe(event) {
            const none = this.$t('classLists.none');
            return this.$t(`classLists.events.${event.kind}`, { from: event.from ?? none, to: event.to ?? none });
        },
        startChange() {
            const e = this.enrollment;
            this.errors = {};
            this.form = {
                roll_no: e.roll_no === null ? '' : String(e.roll_no),
                house: e.house?.id ?? '',
                choices: Object.fromEntries(this.meta.choices.map((g) => [g.key, e.groups.find((x) => x.key === g.key)?.chosen?.id ?? ''])),
                batches: e.batches.map((b) => b.id),
            };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { form } = this;
            const choices = Object.fromEntries(Object.entries(form.choices).map(([key, id]) => [key, id || null]));
            try {
                // Choices first: a batch for a subject newly chosen needs the choice saved.
                this.show(await updateEnrollment(this.enrollmentId, {
                    roll_no: form.roll_no === '' ? null : Number(form.roll_no),
                    house: form.house || null,
                    choices,
                    batches: form.batches,
                }));
                this.form = null;
                notifySuccess(this.$t('classLists.changed', { name: this.studentName }));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startMove() {
            this.errors = {};
            const today = todayIso();
            const { starts_on: first, ends_on: last } = this.enrollment.year;
            this.move = { section: '', effective_on: today < first ? first : (today > last ? last : today), reason: '' };
        },
        async saveMove() {
            this.busy = true;
            this.errors = {};
            try {
                this.show(await moveEnrollment(this.enrollmentId, this.move));
                this.move = null;
                notifySuccess(this.$t('classLists.moved', { name: this.studentName, section: this.enrollment.section.label }));
                this.$emit('moved');
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
