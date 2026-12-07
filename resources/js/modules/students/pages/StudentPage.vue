<template>
    <div>
        <LoadingState v-if="!student && !error" :rows="8" />
        <ErrorState v-else-if="!student" :message="error" @retry="load" />
        <template v-else>
            <PageHeader :title="student.full_name" :subtitle="subtitle">
                <template #actions>
                    <router-link v-if="canEdit" :to="{ name: 'student-edit', params: { id } }" class="btn btn-primary">{{ $t('students.edit') }}</router-link>
                </template>
            </PageHeader>

            <section v-if="student.correction" class="alert alert-warning" role="status" aria-labelledby="student-correction">
                <h2 id="student-correction" class="h6">{{ $t('students.correction.waitingTitle') }}</h2>
                <ul class="mb-2">
                    <li v-for="(change, field) in student.correction.changes" :key="field">
                        {{ $t(`students.correction.fields.${field}`) }}: {{ shownChange(field, change.from) }} → <strong>{{ shownChange(field, change.to) }}</strong>
                    </li>
                </ul>
                <p class="small mb-0">
                    {{ $t('students.correction.askedBy', { name: student.correction.requested_by, date: formatDate(student.correction.requested_on) }) }}
                    {{ $t('students.correction.because', { reason: student.correction.reason }) }}
                    <router-link :to="{ name: 'approvals' }" class="ms-1">{{ $t('students.correction.openApprovals') }}</router-link>
                </p>
            </section>

            <div class="row g-3">
                <div class="col-lg-4">
                    <section class="card" aria-labelledby="student-summary">
                        <div class="card-body">
                            <h2 id="student-summary" class="visually-hidden">{{ $t('students.summary') }}</h2>
                            <div class="vm-student-photo border rounded d-flex align-items-center justify-content-center mb-3">
                                <img v-if="student.photo?.url" :src="student.photo.url" :alt="$t('students.photoOf', { name: student.full_name })" class="mw-100 mh-100">
                                <AppIcon v-else name="user" class="text-body-secondary" />
                            </div>
                            <p v-if="student.name_local" class="mb-1">{{ student.name_local }}</p>
                            <dl class="mb-0">
                                <dt>{{ $t('students.admissionNo') }}</dt>
                                <dd>{{ student.admission_no }}</dd>
                                <template v-if="!student.basic">
                                    <dt>{{ $t('students.admissionDate') }}</dt>
                                    <dd>{{ formatDate(student.admission_date) }} · {{ student.admitted_class }}</dd>
                                </template>
                                <dt>{{ $t('students.status') }}</dt>
                                <dd>{{ $t(`students.statuses.${student.status}`) }}</dd>
                            </dl>
                            <p v-if="student.basic" class="small text-body-secondary mt-3 mb-0">{{ $t('students.basicNote') }}</p>
                        </div>
                    </section>
                </div>
                <div class="col-lg-8">
                    <EnrollmentCard v-if="!student.basic && !student.own && student.enrollments[0]?.status === 'enrolled'" :enrollment-id="student.enrollments[0].id" :student-name="student.full_name" @moved="load" />
                    <StudentFamilyCards v-if="canSeeGuardians" :student="student" />
                    <MedicalCard v-if="canSeeMedical" :student-id="student.id" :student-name="student.full_name" />
                    <LeavingCard v-if="!student.basic && !student.own" :student="student" @changed="(s) => (student = s)" />
                    <TcCard v-if="canSeeTcs && !student.basic && !student.own" :student="student" />
                    <DocumentsCard v-if="!student.basic && !student.own" :student-id="student.id" :student-name="student.full_name" />

                    <section class="card mb-3" aria-labelledby="student-years">
                        <div class="card-body">
                            <h2 id="student-years" class="h5">{{ $t('students.years') }}</h2>
                            <table class="table vm-table mb-0">
                                <caption class="visually-hidden">{{ $t('students.years') }}</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">{{ $t('sections.year') }}</th>
                                        <th scope="col">{{ $t('students.section') }}</th>
                                        <th v-if="!student.basic" scope="col">{{ $t('students.joinedOn') }}</th>
                                        <th scope="col">{{ $t('students.status') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="enrollment in student.enrollments" :key="enrollment.id">
                                        <td>{{ enrollment.year.name }}</td>
                                        <td>{{ enrollment.section.label }}</td>
                                        <td v-if="!student.basic">{{ formatDate(enrollment.joined_on) }}</td>
                                        <td>{{ $t(`students.enrollmentStatuses.${enrollment.status}`) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section v-if="!student.basic" class="card mb-3" aria-labelledby="student-personal">
                        <div class="card-body">
                            <h2 id="student-personal" class="h5">{{ $t('students.personal') }}</h2>
                            <dl class="row mb-0">
                                <template v-for="fact in personal" :key="fact.label">
                                    <dt class="col-sm-4">{{ fact.label }}</dt>
                                    <dd v-if="fact.aadhaar" class="col-sm-8">
                                        <span class="font-monospace">{{ fullAadhaar || fact.value }}</span>
                                        <template v-if="student.aadhaar_full && canSeeFullAadhaar">
                                            <button v-if="!fullAadhaar" type="button" class="btn btn-link btn-sm py-0" :disabled="aadhaarBusy" @click="showAadhaar">{{ $t('students.aadhaarShow') }}</button>
                                            <button v-else type="button" class="btn btn-link btn-sm py-0" @click="fullAadhaar = null">{{ $t('students.aadhaarHide') }}</button>
                                            <small class="d-block text-body-secondary">{{ $t('students.aadhaarLogged') }}</small>
                                        </template>
                                    </dd>
                                    <dd v-else class="col-sm-8">{{ fact.value || '—' }}</dd>
                                </template>
                            </dl>
                        </div>
                    </section>

                    <section v-if="!student.basic" class="card mb-3" aria-labelledby="student-previous">
                        <div class="card-body">
                            <h2 id="student-previous" class="h5">{{ $t('students.previousSchool') }}</h2>
                            <p v-if="!student.previous_school" class="text-body-secondary mb-0">{{ $t('students.noPreviousSchool') }}</p>
                            <dl v-else class="row mb-0">
                                <template v-for="fact in previous" :key="fact.label">
                                    <dt class="col-sm-4">{{ fact.label }}</dt>
                                    <dd class="col-sm-8">{{ fact.value || '—' }}</dd>
                                </template>
                            </dl>
                        </div>
                    </section>

                    <section v-if="customFacts.length" class="card mb-3" aria-labelledby="student-more">
                        <div class="card-body">
                            <h2 id="student-more" class="h5">{{ $t('students.more') }}</h2>
                            <dl class="row mb-0">
                                <template v-for="fact in customFacts" :key="fact.label">
                                    <dt class="col-sm-4">{{ fact.label }}</dt>
                                    <dd class="col-sm-8">{{ fact.value }}</dd>
                                </template>
                            </dl>
                        </div>
                    </section>
                </div>
            </div>
        </template>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchCustomFields } from '@/api/customFields';
import { fetchFullAadhaar, fetchStudent } from '@/api/students';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import StudentFamilyCards from '@/modules/guardians/components/StudentFamilyCards.vue';
import DocumentsCard from '../components/DocumentsCard.vue';
import EnrollmentCard from '../components/EnrollmentCard.vue';
import LeavingCard from '../components/LeavingCard.vue';
import TcCard from '../components/TcCard.vue';
import MedicalCard from '../components/MedicalCard.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate } from '@/utils/format';
import { notifyError } from '@/utils/notify';
import { FLAGS } from '../students';

/** A student's page: the profile, this year's roll number, house, subjects and batches (decision 92), guardians and brothers and sisters (decision 94), medical details and documents (decision 95), the full Aadhaar number where the school keeps it (decision 96), and the class and section of every year (decision 90). */
export default {
    name: 'StudentPage',
    components: { AppIcon, DocumentsCard, EnrollmentCard, ErrorState, LeavingCard, LoadingState, MedicalCard, PageHeader, StudentFamilyCards, TcCard },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return { student: null, customFields: [], error: null, fullAadhaar: null, aadhaarBusy: false };
    },
    computed: {
        canEdit() {
            return useSessionStore().can('students.profile.edit');
        },
        /** Those who see guardians, and a class teacher for her own section's students (decision 103). */
        canSeeGuardians() {
            const session = useSessionStore();
            return session.can('guardians.profile.view') || (session.can('guardians.own.view') && !!this.student?.own_class);
        },
        canSeeFullAadhaar() {
            return useSessionStore().can('students.aadhaar.view_full');
        },
        canSeeMedical() {
            return useSessionStore().can('students.medical.view');
        },
        canSeeTcs() {
            return useSessionStore().can('students.tc.view');
        },
        subtitle() {
            const now = this.student.enrollments[0];
            return now ? `${now.section.label} · ${now.year.name}` : null;
        },
        personal() {
            const s = this.student;
            const named = (group, value) => (value ? this.$t(`students.${group}.${value}`) : null);
            const address = s.address ? [s.address.line, s.address.city, s.address.state_name, s.address.pin_code].filter(Boolean).join(', ') : null;
            return [
                { label: this.$t('students.dateOfBirth'), value: formatDate(s.date_of_birth) },
                { label: this.$t('students.gender'), value: named('genders', s.gender) },
                { label: this.$t('students.bloodGroup'), value: s.blood_group },
                { label: this.$t('students.motherTongue'), value: s.mother_tongue },
                { label: this.$t('students.nationality'), value: s.nationality },
                { label: this.$t('students.religion'), value: named('religions', s.religion) },
                { label: this.$t('students.category'), value: named('categories', s.category) },
                { label: this.$t('students.community'), value: s.community },
                { label: this.$t('students.aadhaar'), value: s.aadhaar_last4 ? `XXXX-XXXX-${s.aadhaar_last4}` : '—', aadhaar: true },
                { label: this.$t('students.apaar'), value: s.apaar_id },
                { label: this.$t('students.pen'), value: s.pen },
                { label: this.$t('students.stateStudentId'), value: s.state_student_id },
                { label: this.$t('students.cwsn'), value: named('cwsnTypes', s.cwsn_type) },
                { label: this.$t('students.udise'), value: FLAGS.filter((f) => s[f]).map((f) => this.$t(`students.flags.${f}`)).join(', ') },
                { label: this.$t('students.address'), value: address },
            ];
        },
        previous() {
            const p = this.student.previous_school ?? {};
            return [
                { label: this.$t('students.previousName'), value: p.name },
                { label: this.$t('students.previousBoard'), value: p.board },
                { label: this.$t('students.previousClass'), value: p.last_class },
                { label: this.$t('students.previousTc'), value: p.tc_no },
                { label: this.$t('students.previousLeftOn'), value: p.left_on ? formatDate(p.left_on) : null },
            ];
        },
        customFacts() {
            const values = this.student.custom_fields ?? {};
            return this.customFields
                .filter((f) => values[f.key] !== undefined && values[f.key] !== null && values[f.key] !== '')
                .map((f) => ({ label: f.label, value: this.shown(f, values[f.key]) }));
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
                // The basic view (decision 97) has no custom fields to show.
                const whole = useSessionStore().can('students.profile.view');
                const [student, fields] = await Promise.all([fetchStudent(this.id), whole ? fetchCustomFields('student') : Promise.resolve([])]);
                this.student = student;
                this.customFields = fields;
                this.fullAadhaar = null;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        /** The whole number is fetched only when asked for; each showing is logged (decision 96). */
        async showAadhaar() {
            this.aadhaarBusy = true;
            try {
                this.fullAadhaar = await fetchFullAadhaar(this.id);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.aadhaarBusy = false;
            }
        },
        /** A corrected field's value in words: a date as the school writes it, a category by its name. */
        shownChange(field, value) {
            if (!value) return this.$t('students.correction.none');
            if (field === 'date_of_birth') return formatDate(value);
            if (field === 'category') return this.$t(`students.categories.${value}`);
            return value;
        },
        shown(field, value) {
            if (field.type === 'yes_no') return value ? this.$t('students.yes') : this.$t('students.no');
            if (field.type === 'date') return formatDate(value);
            if (field.type === 'file') return this.$t('students.fileAttached');
            const label = (v) => field.options?.find((o) => o.value === v)?.label ?? v;
            if (field.type === 'choice') return label(value);
            if (field.type === 'multi_choice') return value.map(label).join(', ');
            return String(value);
        },
    },
};
</script>

<style scoped>
.vm-student-photo {
    width: 8rem;
    height: 10rem;
    background: var(--bs-tertiary-bg);
}
</style>
