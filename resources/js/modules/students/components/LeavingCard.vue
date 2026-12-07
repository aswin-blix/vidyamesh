<template>
    <section class="card mb-3" aria-labelledby="student-leaving">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                <h2 id="student-leaving" class="h5 mb-0 me-auto">{{ $t('students.leaving.title') }}</h2>
                <template v-if="canManage">
                    <button v-if="student.status === 'active'" type="button" class="btn btn-outline-danger btn-sm" @click="startLeave">{{ $t('students.leaving.leave') }}</button>
                    <button v-else-if="['withdrawn', 'struck_off', 'transferred'].includes(student.status)" type="button" class="btn btn-outline-primary btn-sm" @click="startReadmit">{{ $t('students.leaving.readmit') }}</button>
                </template>
            </div>
            <p v-if="!student.status_history.length" class="text-body-secondary mb-0">{{ $t('students.leaving.none') }}</p>
            <ol v-else class="list-unstyled mb-0">
                <li v-for="(change, index) in student.status_history" :key="index" class="border-bottom py-2">
                    <span class="fw-semibold">{{ $t(`students.statuses.${change.to}`) }}</span>
                    <span class="text-body-secondary"> · {{ formatDate(change.on) }}</span>
                    <span class="d-block small">{{ change.reason }}</span>
                    <span v-if="change.by" class="d-block small text-body-secondary">{{ $t('students.leaving.by', { name: change.by }) }}</span>
                </li>
            </ol>
        </div>

        <AppModal :open="!!leaving" :title="$t('students.leaving.leaveTitle', { name: student.full_name })" @close="leaving = null">
            <form v-if="leaving" id="student-leave-form" novalidate @submit.prevent="leave">
                <FormErrors :errors="errors" />
                <fieldset class="mb-3">
                    <legend class="form-label fs-6">{{ $t('students.leaving.how') }}</legend>
                    <div v-for="status in ['withdrawn', 'struck_off']" :key="status" class="form-check">
                        <input :id="`leave-${status}`" v-model="leaving.status" class="form-check-input" type="radio" :value="status">
                        <label :for="`leave-${status}`" class="form-check-label">{{ $t(`students.leaving.kinds.${status}`) }}</label>
                    </div>
                </fieldset>
                <DateField v-model="leaving.effectiveOn" :label="$t('students.leaving.lastDay')" :error="errors.effective_on" required />
                <TextField v-model="leaving.reason" :label="$t('classLists.reason')" :maxlength="300" :error="errors.reason" required />
                <p class="small text-body-secondary mb-0">{{ $t('students.leaving.leaveHelp') }}</p>
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="leaving = null">{{ $t('common.cancel') }}</button>
                <button type="submit" form="student-leave-form" class="btn btn-danger" :disabled="busy">{{ $t('students.leaving.leaveButton') }}</button>
            </template>
        </AppModal>

        <AppModal :open="!!readmitting" :title="$t('students.leaving.readmitTitle', { name: student.full_name })" @close="readmitting = null">
            <form v-if="readmitting" id="student-readmit-form" novalidate @submit.prevent="readmit">
                <FormErrors :errors="errors" />
                <SelectField v-model="readmitting.section" :label="$t('students.section')" :options="sectionOptions" :placeholder="$t('students.chooseSection')" :error="errors.section" required />
                <DateField v-model="readmitting.effectiveOn" :label="$t('students.leaving.backOn')" :error="errors.effective_on" required />
                <TextField v-model="readmitting.reason" :label="$t('classLists.reason')" :maxlength="300" :error="errors.reason" required />
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="readmitting = null">{{ $t('common.cancel') }}</button>
                <button type="submit" form="student-readmit-form" class="btn btn-primary" :disabled="busy">{{ $t('students.leaving.readmit') }}</button>
            </template>
        </AppModal>
    </section>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchStudentChoices, readmitStudent, studentLeaves } from '@/api/students';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate, todayIso } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';

/**
 * A student's leaving and coming back (decision 106): withdrawn or struck off on a date for a
 * reason, re-admitted into a section, and the history of each step.
 */
export default {
    name: 'LeavingCard',
    components: { AppModal, DateField, FormErrors, SelectField, TextField },
    props: {
        student: { type: Object, required: true },
    },
    emits: ['changed'],
    data() {
        return { leaving: null, readmitting: null, choices: null, errors: {}, busy: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('students.leaving.manage');
        },
        sectionOptions() {
            return (this.choices?.years ?? []).filter((y) => y.open)
                .flatMap((y) => y.sections.map((s) => ({ value: s.id, label: `${s.label} · ${y.name}` })));
        },
    },
    methods: {
        formatDate,
        startLeave() {
            this.errors = {};
            this.leaving = { status: 'withdrawn', effectiveOn: todayIso(), reason: '' };
        },
        async startReadmit() {
            this.errors = {};
            this.readmitting = { section: '', effectiveOn: todayIso(), reason: '' };
            this.choices ??= await fetchStudentChoices();
        },
        fail(error) {
            const errors = error.response?.data?.errors;
            this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([k, m]) => [k, m[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
        },
        async leave() {
            this.busy = true;
            this.errors = {};
            try {
                const student = await studentLeaves(this.student.id, this.leaving);
                notifySuccess(this.$t(`students.leaving.done.${this.leaving.status}`, { name: student.full_name }));
                this.leaving = null;
                this.$emit('changed', student);
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },
        async readmit() {
            this.busy = true;
            this.errors = {};
            try {
                const student = await readmitStudent(this.student.id, this.readmitting);
                notifySuccess(this.$t('students.leaving.done.readmitted', { name: student.full_name }));
                this.readmitting = null;
                this.$emit('changed', student);
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
