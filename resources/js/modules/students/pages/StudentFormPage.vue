<template>
    <div>
        <PageHeader :title="editing ? $t('students.editTitle', { name: savedName }) : $t('students.admitTitle')" :subtitle="editing ? null : $t('students.admitIntro')" />

        <LoadingState v-if="!form && !error" :rows="8" />
        <ErrorState v-else-if="!form" :message="error" @retry="start" />
        <form v-else id="student-form" novalidate @submit.prevent="save">
            <FormErrors :errors="errors" />

            <section class="card mb-3" aria-labelledby="student-admission">
                <div class="card-body">
                    <h2 id="student-admission" class="h5">{{ $t('students.admission') }}</h2>
                    <div class="row">
                        <template v-if="!editing">
                            <div class="col-md-4">
                                <SelectField v-model="form.year" :label="$t('sections.year')" :options="yearOptions" required @update:model-value="form.section = ''" />
                            </div>
                            <div class="col-md-4">
                                <SelectField v-model="form.section" :label="$t('students.section')" :options="sectionOptions" :placeholder="$t('students.chooseSection')" :error="errors.section" required />
                            </div>
                        </template>
                        <div class="col-md-4">
                            <DateField v-model="form.admission_date" :label="$t('students.admissionDate')" :error="errors.admission_date" required />
                        </div>
                        <div class="col-md-4">
                            <TextField v-model="form.admission_no" :label="$t('students.admissionNo')" :hint="editing ? null : $t('students.admissionNoHint')" :maxlength="40" :error="errors.admission_no" :required="editing" />
                        </div>
                    </div>
                </div>
            </section>

            <section class="card mb-3" aria-labelledby="student-personal">
                <div class="card-body">
                    <h2 id="student-personal" class="h5">{{ $t('students.personal') }}</h2>
                    <StudentPhoto v-model="form.photo" :url="photoUrl" :name="form.full_name" :error="errors.photo" />
                    <div class="row">
                        <div class="col-md-6">
                            <TextField v-model="form.full_name" :label="$t('students.fullName')" :hint="$t('students.fullNameHint')" :maxlength="150" :error="errors.full_name" required />
                        </div>
                        <div class="col-md-6">
                            <TextField v-model="form.name_local" :label="$t('students.nameLocal')" :maxlength="150" :error="errors.name_local" />
                        </div>
                        <div class="col-md-4">
                            <DateField v-model="form.date_of_birth" :label="$t('students.dateOfBirth')" :error="errors.date_of_birth" required />
                        </div>
                        <div class="col-md-4">
                            <SelectField v-model="form.gender" :label="$t('students.gender')" :options="options('genders', GENDERS)" :placeholder="$t('students.choose')" :error="errors.gender" required />
                        </div>
                        <div class="col-md-4">
                            <SelectField v-model="form.blood_group" :label="$t('students.bloodGroup')" :options="bloodGroupOptions" :error="errors.blood_group" />
                        </div>
                        <div class="col-md-4">
                            <TextField v-model="form.mother_tongue" :label="$t('students.motherTongue')" :maxlength="40" :error="errors.mother_tongue" />
                        </div>
                        <div class="col-md-4">
                            <TextField v-model="form.nationality" :label="$t('students.nationality')" :maxlength="40" :error="errors.nationality" />
                        </div>
                        <div class="col-md-4">
                            <SelectField v-model="form.religion" :label="$t('students.religion')" :options="options('religions', RELIGIONS, true)" :error="errors.religion" />
                        </div>
                        <div class="col-md-4">
                            <SelectField v-model="form.category" :label="$t('students.category')" :options="options('categories', CATEGORIES, true)" :error="errors.category" />
                        </div>
                        <div class="col-md-4">
                            <TextField v-model="form.community" :label="$t('students.community')" :hint="$t('students.communityHint')" :maxlength="60" :error="errors.community" />
                        </div>
                    </div>
                    <div v-if="editing && waitingCorrection" class="alert alert-warning mb-0" role="status">{{ $t('students.correction.waitingForm') }}</div>
                    <div v-else-if="correcting" class="alert alert-info mb-0">
                        <p>{{ $t('students.correction.notice') }}</p>
                        <TextField v-model="form.correction_reason" :label="$t('students.correction.reason')" :hint="$t('students.correction.reasonHint')" :maxlength="300" :error="errors.correction_reason" required />
                    </div>
                </div>
            </section>

            <section class="card mb-3" aria-labelledby="student-ids">
                <div class="card-body">
                    <h2 id="student-ids" class="h5">{{ $t('students.identifiers') }}</h2>
                    <div class="row">
                        <div v-if="keepsFullAadhaar" class="col-md-3">
                            <TextField v-model="form.aadhaar" :label="$t('students.aadhaarFull')" :hint="aadhaarHint" :maxlength="14" inputmode="numeric" autocomplete="off" :error="errors.aadhaar || errors.aadhaar_last4" />
                            <button v-if="form.aadhaar_last4" type="button" class="btn btn-link btn-sm p-0" @click="removeAadhaar">{{ $t('students.aadhaarRemove') }}</button>
                        </div>
                        <div v-else class="col-md-3">
                            <TextField v-model="form.aadhaar_last4" :label="$t('students.aadhaarLast4')" :hint="$t('students.aadhaarHint')" :maxlength="4" inputmode="numeric" :error="errors.aadhaar_last4" />
                        </div>
                        <div class="col-md-3">
                            <TextField v-model="form.apaar_id" :label="$t('students.apaar')" :maxlength="14" inputmode="numeric" :error="errors.apaar_id" />
                        </div>
                        <div class="col-md-3">
                            <TextField v-model="form.pen" :label="$t('students.pen')" :maxlength="13" inputmode="numeric" :error="errors.pen" />
                        </div>
                        <div class="col-md-3">
                            <TextField v-model="form.state_student_id" :label="$t('students.stateStudentId')" :hint="$t('students.stateStudentIdHint')" :maxlength="30" :error="errors.state_student_id" />
                        </div>
                    </div>
                    <fieldset>
                        <legend class="form-label fs-6">{{ $t('students.udise') }}</legend>
                        <div v-for="flag in flags" :key="flag" class="form-check">
                            <input :id="`student-${flag}`" v-model="form[flag]" class="form-check-input" type="checkbox">
                            <label :for="`student-${flag}`" class="form-check-label">{{ $t(`students.flags.${flag}`) }}</label>
                        </div>
                        <div v-if="errors.is_single_girl_child" class="text-danger small" role="alert">{{ errors.is_single_girl_child }}</div>
                    </fieldset>
                    <div class="row mt-3">
                        <div class="col-md-6">
                            <SelectField v-model="form.cwsn_type" :label="$t('students.cwsn')" :hint="$t('students.cwsnHint')" :options="options('cwsnTypes', CWSN, true)" :error="errors.cwsn_type" />
                        </div>
                    </div>
                </div>
            </section>

            <section class="card mb-3" aria-labelledby="student-address">
                <div class="card-body">
                    <h2 id="student-address" class="h5">{{ $t('students.address') }}</h2>
                    <div class="row">
                        <div class="col-12">
                            <TextField v-model="form.address.line" :label="$t('students.addressLine')" :maxlength="300" :error="errors['address.line']" />
                        </div>
                        <div class="col-md-4">
                            <TextField v-model="form.address.city" :label="$t('students.city')" :maxlength="100" :error="errors['address.city']" />
                        </div>
                        <div class="col-md-4">
                            <SelectField v-model="form.address.state" :label="$t('students.state')" :options="stateOptions" :error="errors['address.state']" />
                        </div>
                        <div class="col-md-4">
                            <TextField v-model="form.address.pin_code" :label="$t('students.pinCode')" :maxlength="6" inputmode="numeric" :error="errors['address.pin_code']" />
                        </div>
                    </div>
                </div>
            </section>

            <section class="card mb-3" aria-labelledby="student-previous">
                <div class="card-body">
                    <h2 id="student-previous" class="h5">{{ $t('students.previousSchool') }}</h2>
                    <div class="row">
                        <div class="col-md-6">
                            <TextField v-model="form.previous_school.name" :label="$t('students.previousName')" :maxlength="150" :error="errors['previous_school.name']" />
                        </div>
                        <div class="col-md-6">
                            <TextField v-model="form.previous_school.board" :label="$t('students.previousBoard')" :maxlength="60" :error="errors['previous_school.board']" />
                        </div>
                        <div class="col-md-4">
                            <TextField v-model="form.previous_school.last_class" :label="$t('students.previousClass')" :maxlength="40" :error="errors['previous_school.last_class']" />
                        </div>
                        <div class="col-md-4">
                            <TextField v-model="form.previous_school.tc_no" :label="$t('students.previousTc')" :maxlength="40" :error="errors['previous_school.tc_no']" />
                        </div>
                        <div class="col-md-4">
                            <DateField v-model="form.previous_school.left_on" :label="$t('students.previousLeftOn')" :error="errors['previous_school.left_on']" />
                        </div>
                    </div>
                </div>
            </section>

            <section v-if="customFields.length" class="card mb-3" aria-labelledby="student-custom">
                <div class="card-body">
                    <h2 id="student-custom" class="h5">{{ $t('students.more') }}</h2>
                    <CustomFieldInputs v-model="form.custom_fields" :fields="customFields" entity="student" :errors="errors" />
                </div>
            </section>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary" :disabled="busy">{{ editing ? $t('students.save') : $t('students.admitButton') }}</button>
                <router-link :to="editing ? { name: 'student', params: { id } } : { name: 'students' }" class="btn btn-outline-secondary">{{ $t('common.cancel') }}</router-link>
            </div>
        </form>
    </div>
</template>

<script>
import { mapState } from 'pinia';
import { errorMessage } from '@/api/client';
import { fetchCustomFields } from '@/api/customFields';
import { admitStudent, fetchStudent, fetchStudentChoices, updateStudent } from '@/api/students';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import CustomFieldInputs from '@/components/form/CustomFieldInputs.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { notifySuccess } from '@/utils/notify';
import StudentPhoto from '../components/StudentPhoto.vue';
import { BLOOD_GROUPS, CATEGORIES, CWSN, FLAGS, GENDERS, RELIGIONS } from '../students';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/** What only a correction changes once a student is admitted (decision 98). */
const CORRECTED = ['full_name', 'date_of_birth', 'category'];

const PROFILE = [
    'admission_no', 'admission_date', 'full_name', 'name_local', 'date_of_birth', 'gender', 'blood_group', 'category', 'religion',
    'community', 'mother_tongue', 'nationality', 'aadhaar_last4', 'apaar_id', 'pen', 'state_student_id', 'cwsn_type', ...FLAGS,
];

/**
 * Admitting a student into a section of a year, and changing a student's details (decision 90).
 * The admission number comes from the school's series unless one is typed.
 */
export default {
    name: 'StudentFormPage',
    components: { CustomFieldInputs, DateField, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, StudentPhoto, TextField },
    props: {
        /** The student's ID when changing one; none when admitting. */
        id: { type: String, default: null },
    },
    data() {
        return {
            GENDERS, RELIGIONS, CATEGORIES, CWSN, choices: null, customFields: [], form: null, savedName: '', savedAadhaar: { last4: null, full: false },
            saved: null, waitingCorrection: null,
            photoUrl: null, errors: {}, error: null, busy: false,
        };
    },
    computed: {
        ...mapState(useSessionStore, ['feature']),
        /** Name, date of birth and category change only with the Principal's approval (decision 98). */
        correcting() {
            return this.editing && !!this.saved && CORRECTED.some((k) => (this.form[k] || '') !== (this.saved[k] || ''));
        },
        /** Where the school keeps the full Aadhaar number (decision 96), it is typed whole. */
        keepsFullAadhaar() {
            return this.feature('full_aadhaar');
        },
        /** What is kept now: the whole number is never sent back to the form, only typed again to change it. */
        aadhaarHint() {
            const masked = this.form.aadhaar_last4 ? `XXXX-XXXX-${this.form.aadhaar_last4}` : null;
            if (this.savedAadhaar.last4 && !this.form.aadhaar_last4) return this.$t('students.aadhaarWillBeRemoved');
            if (masked && this.savedAadhaar.full) return this.$t('students.aadhaarKeptFull', { masked });
            if (masked) return this.$t('students.aadhaarKeptLast4', { masked });
            return this.$t('students.aadhaarFullHint');
        },
        editing() {
            return this.id !== null;
        },
        flags() {
            return this.form?.gender === 'female' ? FLAGS : FLAGS.filter((f) => f !== 'is_single_girl_child');
        },
        yearOptions() {
            return (this.choices?.years ?? []).filter((y) => y.open).map((y) => ({ value: y.id, label: y.is_current ? this.$t('sections.currentYear', { name: y.name }) : y.name }));
        },
        sectionOptions() {
            const year = this.choices?.years.find((y) => y.id === this.form?.year);
            return (year?.sections ?? []).map((s) => ({ value: s.id, label: s.label }));
        },
        stateOptions() {
            return [{ value: '', label: this.$t('students.none') }, ...(this.choices?.states ?? []).map((s) => ({ value: s.code, label: s.name }))];
        },
        bloodGroupOptions() {
            return [{ value: '', label: this.$t('students.notKnown') }, ...BLOOD_GROUPS.map((b) => ({ value: b, label: b }))];
        },
    },
    created() {
        this.start();
    },
    methods: {
        options(group, values, optional = false) {
            const list = values.map((v) => ({ value: v, label: this.$t(`students.${group}.${v}`) }));
            return optional ? [{ value: '', label: this.$t('students.notGiven') }, ...list] : list;
        },
        async start() {
            this.error = null;
            try {
                const [choices, customFields, student] = await Promise.all([
                    fetchStudentChoices(),
                    fetchCustomFields('student'),
                    this.editing ? fetchStudent(this.id) : Promise.resolve(null),
                ]);
                this.choices = choices;
                this.customFields = customFields.filter((f) => !f.archived);
                this.form = student ? this.fromStudent(student) : this.blank();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        blank() {
            const year = this.choices.years.find((y) => y.open && y.is_current) ?? this.choices.years.find((y) => y.open);
            const form = Object.fromEntries(PROFILE.map((k) => [k, FLAGS.includes(k) ? false : '']));
            return {
                ...form,
                year: year?.id ?? '',
                section: '',
                nationality: 'Indian',
                admission_date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date()),
                photo: null,
                address: { line: '', city: '', state: '', pin_code: '' },
                previous_school: { name: '', board: '', last_class: '', tc_no: '', left_on: '' },
                custom_fields: {},
                aadhaar: '',
            };
        },
        fromStudent(student) {
            this.savedName = student.full_name;
            this.savedAadhaar = { last4: student.aadhaar_last4, full: student.aadhaar_full };
            this.saved = Object.fromEntries(CORRECTED.map((k) => [k, student[k] ?? '']));
            this.waitingCorrection = student.correction;
            this.photoUrl = student.photo?.url ?? null;
            return {
                ...Object.fromEntries(PROFILE.map((k) => [k, student[k] ?? (FLAGS.includes(k) ? false : '')])),
                photo: student.photo?.id ?? null,
                address: { line: '', city: '', state: '', pin_code: '', ...(student.address ?? {}) },
                previous_school: { name: '', board: '', last_class: '', tc_no: '', left_on: '', ...(student.previous_school ?? {}) },
                custom_fields: { ...student.custom_fields },
                aadhaar: '',
            };
        },
        removeAadhaar() {
            this.form.aadhaar = '';
            this.form.aadhaar_last4 = '';
        },
        body() {
            const blank = (v) => (v === '' ? null : v);
            const group = (values) => Object.fromEntries(Object.entries(values).filter(([k]) => k !== 'state_name').map(([k, v]) => [k, blank(v)]));
            const body = {
                ...Object.fromEntries(PROFILE.map((k) => [k, blank(this.form[k])])),
                is_single_girl_child: this.form.gender === 'female' && this.form.is_single_girl_child,
                photo: this.form.photo,
                address: group(this.form.address),
                previous_school: group(this.form.previous_school),
                custom_fields: this.form.custom_fields,
            };
            // Typed whole, the number brings its last four digits; left empty, what is kept stays.
            if (this.keepsFullAadhaar) body.aadhaar = blank(this.form.aadhaar);
            if (this.correcting) body.correction_reason = blank(this.form.correction_reason ?? '');
            if (!this.editing) body.section = this.form.section;
            return body;
        },
        async save() {
            this.busy = true;
            this.errors = {};
            try {
                const student = this.editing ? await updateStudent(this.id, this.body()) : await admitStudent(this.body());
                if (this.correcting && student.correction) notifySuccess(this.$t('students.correction.sent', { name: student.full_name }));
                else notifySuccess(this.editing ? this.$t('students.saved', { name: student.full_name }) : this.$t('students.admitted', { name: student.full_name, number: student.admission_no }));
                this.$router.push({ name: 'student', params: { id: student.id } });
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
                window.scrollTo({ top: 0, behavior: 'smooth' });
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
