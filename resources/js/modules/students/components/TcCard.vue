<template>
    <section class="card mb-3" aria-labelledby="student-tc">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                <h2 id="student-tc" class="h5 mb-0 me-auto">{{ $t('students.tc.title') }}</h2>
                <button v-if="canAsk && meta.may_ask" type="button" class="btn btn-outline-primary btn-sm" @click="start">{{ $t('students.tc.ask') }}</button>
            </div>
            <LoadingState v-if="loading" :rows="2" />
            <ErrorState v-else-if="error" :message="error" @retry="load" />
            <p v-else-if="!certificates.length" class="text-body-secondary mb-0">{{ $t('students.tc.none') }}</p>
            <ul v-else class="list-unstyled mb-0">
                <li v-for="tc in certificates" :key="tc.id" class="border-bottom py-2 d-flex flex-wrap align-items-start gap-2">
                    <div class="me-auto">
                        <span class="fw-semibold">{{ tc.tc_no ?? $t('students.tc.notNumbered') }}</span>
                        <span class="badge ms-2" :class="badge(tc.status)">{{ $t(`students.tc.statuses.${tc.status}`) }}</span>
                        <span class="d-block small">{{ $t('students.tc.line', { class: tc.class, date: formatDate(tc.last_attended_on), language: $t(`students.tc.languages.${tc.language}`) }) }}</span>
                        <span v-if="tc.issued_on" class="d-block small text-body-secondary">{{ $t('students.tc.issuedOn', { date: formatDate(tc.issued_on) }) }}</span>
                        <span v-if="tc.cancel_reason" class="d-block small text-body-secondary">{{ $t('students.tc.cancelReason', { reason: tc.cancel_reason }) }}</span>
                    </div>
                    <a v-if="tc.document_id" :href="pdfUrl(tc.document_id)" target="_blank" rel="noopener" class="btn btn-link btn-sm">{{ $t('students.tc.open', { number: tc.tc_no }) }}</a>
                    <button v-if="canAsk && tc.status === 'issued'" type="button" class="btn btn-outline-danger btn-sm" @click="startCancel(tc)">{{ $t('students.tc.cancel') }}</button>
                </li>
            </ul>
        </div>

        <AppDrawer :open="!!form" :title="$t('students.tc.askTitle', { name: student.full_name })" @close="form = null">
            <form v-if="form" id="student-tc-form" novalidate @submit.prevent="ask">
                <FormErrors :errors="errors" />
                <SelectField v-model="form.language" :label="$t('students.tc.language')" :options="languageOptions" :error="errors.language" required />
                <DateField v-if="!meta.last_attended_on" v-model="form.lastAttendedOn" :label="$t('students.tc.lastDay')" :error="errors.last_attended_on" required />
                <p v-else class="small">{{ $t('students.tc.leftOn', { date: formatDate(meta.last_attended_on) }) }}</p>
                <DateField v-model="form.appliedOn" :label="$t('students.tc.appliedOn')" :error="errors.applied_on" required />
                <TextField v-model="form.reason" :label="$t('students.tc.reason')" :maxlength="300" :error="errors.reason" required />
                <TextField v-model="form.goingTo" :label="$t('students.tc.goingTo')" :maxlength="200" :error="errors.going_to" />
                <TextField v-model="form.conduct" :label="$t('students.tc.conduct')" :maxlength="100" :error="errors.conduct" required />
                <SelectField v-model="form.promotion" :label="$t('students.tc.promotion')" :options="promotionOptions" :error="errors.promotion" required />
                <div class="row g-2">
                    <div class="col-6"><TextField v-model="form.workingDays" type="number" inputmode="numeric" :label="$t('students.tc.workingDays')" :error="errors.working_days" /></div>
                    <div class="col-6"><TextField v-model="form.daysPresent" type="number" inputmode="numeric" :label="$t('students.tc.daysPresent')" :error="errors.days_present" /></div>
                </div>
                <p class="small text-body-secondary">{{ $t('students.tc.daysHelp') }}</p>
                <TextField v-model="form.remarks" :label="$t('students.tc.remarks')" :maxlength="300" :error="errors.remarks" />
                <p class="small text-body-secondary mb-0">{{ $t('students.tc.askHelp') }}</p>
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
                <button type="submit" form="student-tc-form" class="btn btn-primary" :disabled="busy">{{ $t('students.tc.send') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="!!cancelling" :title="$t('students.tc.cancelTitle', { number: cancelling?.tc_no })" @close="cancelling = null">
            <form v-if="cancelling" id="student-tc-cancel-form" novalidate @submit.prevent="cancel">
                <FormErrors :errors="errors" />
                <TextField v-model="cancelling.reason" :label="$t('classLists.reason')" :maxlength="300" :error="errors.reason" required />
                <p class="small text-body-secondary mb-0">{{ $t('students.tc.cancelHelp') }}</p>
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="cancelling = null">{{ $t('common.cancel') }}</button>
                <button type="submit" form="student-tc-cancel-form" class="btn btn-danger" :disabled="busy">{{ $t('students.tc.send') }}</button>
            </template>
        </AppModal>
    </section>
</template>

<script>
import { errorMessage } from '@/api/client';
import { askForTc, askToCancelTc, fetchStudentTcs, tcPdfUrl } from '@/api/students';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppModal from '@/components/layout/AppModal.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate, todayIso } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';

/**
 * A student's transfer certificates (decision 107): asking for one, filled from the records and
 * sent to the Principal; each TC with its number, status and PDF; asking to cancel one.
 */
export default {
    name: 'TcCard',
    components: { AppDrawer, AppModal, DateField, ErrorState, FormErrors, LoadingState, SelectField, TextField },
    props: {
        student: { type: Object, required: true },
    },
    data() {
        return { certificates: [], meta: { may_ask: false, last_attended_on: null }, loading: true, error: null, form: null, cancelling: null, errors: {}, busy: false };
    },
    computed: {
        canAsk() {
            return useSessionStore().can('students.leaving.manage');
        },
        languageOptions() {
            return ['en', 'ta', 'hi'].map((l) => ({ value: l, label: this.$t(`students.tc.languages.${l}`) }));
        },
        promotionOptions() {
            return ['yes', 'no', 'results_awaited'].map((p) => ({ value: p, label: this.$t(`students.tc.promotions.${p}`) }));
        },
    },
    watch: {
        'student.status'() {
            this.load();
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        pdfUrl: tcPdfUrl,
        badge(status) {
            return { issued: 'text-bg-success', pending: 'text-bg-warning', cancel_pending: 'text-bg-warning', cancelled: 'text-bg-secondary', refused: 'text-bg-light border' }[status];
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const answer = await fetchStudentTcs(this.student.id);
                this.certificates = answer.data;
                this.meta = answer.meta;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        start() {
            this.errors = {};
            this.form = {
                language: 'en', lastAttendedOn: todayIso(), appliedOn: todayIso(), reason: '', goingTo: '',
                conduct: this.$t('students.tc.conductDefault'), promotion: 'yes', workingDays: '', daysPresent: '', remarks: '',
            };
        },
        startCancel(tc) {
            this.errors = {};
            this.cancelling = { id: tc.id, tc_no: tc.tc_no, reason: '' };
        },
        fail(error) {
            const errors = error.response?.data?.errors;
            this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([k, m]) => [k, m[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
        },
        async ask() {
            this.busy = true;
            this.errors = {};
            try {
                const answer = await askForTc(this.student.id, this.form);
                this.certificates = answer.data;
                this.meta = answer.meta;
                this.form = null;
                notifySuccess(this.$t('students.tc.asked', { name: this.student.full_name }));
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },
        async cancel() {
            this.busy = true;
            this.errors = {};
            try {
                await askToCancelTc(this.cancelling.id, this.cancelling.reason);
                notifySuccess(this.$t('students.tc.cancelAsked', { number: this.cancelling.tc_no }));
                this.cancelling = null;
                await this.load();
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
