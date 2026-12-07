<template>
    <div>
        <PageHeader :title="editing ? $t('staff.editTitle', { name: savedName }) : $t('staff.addTitle')" :subtitle="editing ? null : $t('staff.addIntro')" />

        <LoadingState v-if="!form && !error" :rows="8" />
        <ErrorState v-else-if="!form" :message="error" @retry="start" />
        <form v-else id="staff-form" novalidate @submit.prevent="save">
            <FormErrors :errors="errors" />

            <section class="card mb-3" aria-labelledby="staff-form-work">
                <div class="card-body">
                    <h2 id="staff-form-work" class="h5">{{ $t('staff.work') }}</h2>
                    <div class="row">
                        <div class="col-md-4">
                            <TextField v-model="form.employee_code" :label="$t('staff.employeeCode')" :hint="editing ? null : $t('staff.employeeCodeHint')" :maxlength="30" :error="errors.employee_code" :required="editing" />
                        </div>
                        <div class="col-md-4">
                            <SelectField v-model="form.staff_type" :label="$t('staff.type')" :options="options('types', TYPES)" :placeholder="$t('staff.choose')" :error="errors.staff_type" required />
                        </div>
                        <div v-if="form.staff_type === 'teaching'" class="col-md-4">
                            <SelectField v-model="form.classification" :label="$t('staff.classification')" :options="options('classifications', CLASSIFICATIONS, true)" :error="errors.classification" />
                        </div>
                        <div class="col-md-4">
                            <SelectField v-model="form.designation" :label="$t('staff.designation')" :options="listOptions('designations', saved?.designation)" :error="errors.designation" />
                        </div>
                        <div class="col-md-4">
                            <SelectField v-model="form.department" :label="$t('staff.department')" :options="listOptions('departments', saved?.department)" :error="errors.department" />
                        </div>
                        <div class="col-md-4">
                            <SelectField v-model="form.reports_to" :label="$t('staff.reportsTo')" :options="managerOptions" :error="errors.reports_to" />
                        </div>
                        <div class="col-md-4">
                            <DateField v-model="form.joined_on" :label="$t('staff.joinedOn')" :error="errors.joined_on" required />
                        </div>
                        <div class="col-md-4">
                            <DateField v-model="form.confirmed_on" :label="$t('staff.confirmedOn')" :error="errors.confirmed_on" />
                        </div>
                        <div class="col-md-4">
                            <DateField v-model="form.police_verified_on" :label="$t('staff.policeVerifiedOn')" :hint="$t('staff.policeHint')" :error="errors.police_verified_on" />
                        </div>
                    </div>
                </div>
            </section>

            <section class="card mb-3" aria-labelledby="staff-form-personal">
                <div class="card-body">
                    <h2 id="staff-form-personal" class="h5">{{ $t('staff.personal') }}</h2>
                    <StudentPhoto v-model="form.photo" :url="photoUrl" :name="form.full_name" category="staff.photo" :error="errors.photo" />
                    <div class="row">
                        <div class="col-md-6">
                            <TextField v-model="form.full_name" :label="$t('staff.fullName')" :hint="$t('staff.fullNameHint')" :maxlength="150" :error="errors.full_name" required />
                        </div>
                        <div class="col-md-6">
                            <TextField v-model="form.name_local" :label="$t('staff.nameLocal')" :maxlength="150" :error="errors.name_local" />
                        </div>
                        <div class="col-md-4">
                            <SelectField v-model="form.gender" :label="$t('staff.gender')" :options="options('genders', GENDERS)" :placeholder="$t('staff.choose')" :error="errors.gender" required />
                        </div>
                        <div class="col-md-4">
                            <DateField v-model="form.date_of_birth" :label="$t('staff.dateOfBirth')" :error="errors.date_of_birth" />
                        </div>
                        <div class="col-md-4">
                            <TextField v-model="form.mobile" :label="$t('staff.mobile')" :maxlength="16" inputmode="tel" :error="errors.mobile" />
                        </div>
                        <div class="col-md-6">
                            <TextField v-model="form.email" :label="$t('staff.email')" type="email" :maxlength="150" :error="errors.email" />
                        </div>
                        <div class="col-md-3">
                            <TextField v-model="form.aadhaar_last4" :label="$t('students.aadhaarLast4')" :hint="$t('students.aadhaarHint')" :maxlength="4" inputmode="numeric" :error="errors.aadhaar_last4" />
                        </div>
                    </div>
                </div>
            </section>

            <section class="card mb-3" aria-labelledby="staff-form-address">
                <div class="card-body">
                    <h2 id="staff-form-address" class="h5">{{ $t('staff.address') }}</h2>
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

            <section v-if="customFields.length" class="card mb-3" aria-labelledby="staff-form-custom">
                <div class="card-body">
                    <h2 id="staff-form-custom" class="h5">{{ $t('staff.more') }}</h2>
                    <CustomFieldInputs v-model="form.custom_fields" :fields="customFields" entity="staff" :errors="errors" />
                </div>
            </section>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary" :disabled="busy">{{ editing ? $t('staff.save') : $t('staff.addButton') }}</button>
                <router-link :to="editing ? { name: 'staff-member', params: { id } } : { name: 'staff' }" class="btn btn-outline-secondary">{{ $t('common.cancel') }}</router-link>
            </div>
        </form>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchCustomFields } from '@/api/customFields';
import { addStaff, fetchStaffChoices, fetchStaffMember, updateStaff } from '@/api/staff';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import CustomFieldInputs from '@/components/form/CustomFieldInputs.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import StudentPhoto from '@/modules/students/components/StudentPhoto.vue';
import { todayIso } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';
import { CLASSIFICATIONS, GENDERS, TYPES } from '../staff';

const FIELDS = ['employee_code', 'full_name', 'name_local', 'gender', 'date_of_birth', 'mobile', 'email', 'staff_type', 'classification', 'joined_on', 'confirmed_on', 'police_verified_on', 'aadhaar_last4'];

/** Adding a member of staff and changing their record (decision 100). The employee number comes from the school's series unless one is typed. */
export default {
    name: 'StaffFormPage',
    components: { CustomFieldInputs, DateField, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, StudentPhoto, TextField },
    props: {
        /** The member's ID when changing; none when adding. */
        id: { type: String, default: null },
    },
    data() {
        return { GENDERS, TYPES, CLASSIFICATIONS, choices: null, customFields: [], form: null, saved: null, savedName: '', photoUrl: null, errors: {}, error: null, busy: false };
    },
    computed: {
        editing() {
            return this.id !== null;
        },
        managerOptions() {
            return [{ value: '', label: this.$t('staff.nobody') }, ...(this.choices?.managers ?? []).filter((m) => m.id !== this.id)
                .map((m) => ({ value: m.id, label: m.designation ? `${m.name} (${m.designation})` : m.name }))];
        },
        stateOptions() {
            return [{ value: '', label: this.$t('students.none') }, ...(this.choices?.states ?? []).map((s) => ({ value: s.code, label: s.name }))];
        },
    },
    created() {
        this.start();
    },
    methods: {
        options(group, values, optional = false) {
            const list = values.map((v) => ({ value: v, label: this.$t(`staff.${group}.${v}`) }));
            return optional ? [{ value: '', label: this.$t('staff.notGiven') }, ...list] : list;
        },
        /** The list, and the member's own item if it has been archived since: they keep it. */
        listOptions(list, own) {
            const items = this.choices?.[list] ?? [];
            const all = own && !items.some((i) => i.id === own.id) ? [...items, own] : items;
            return [{ value: '', label: this.$t('staff.notGiven') }, ...all.map((i) => ({ value: i.id, label: i.name }))];
        },
        async start() {
            this.error = null;
            try {
                const [choices, customFields, member] = await Promise.all([
                    fetchStaffChoices(),
                    fetchCustomFields('staff'),
                    this.editing ? fetchStaffMember(this.id) : Promise.resolve(null),
                ]);
                this.choices = choices;
                this.customFields = customFields.filter((f) => !f.archived);
                this.form = member ? this.fromMember(member) : this.blank();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        blank() {
            return {
                ...Object.fromEntries(FIELDS.map((k) => [k, ''])),
                joined_on: todayIso(), department: '', designation: '', reports_to: '', photo: null,
                address: { line: '', city: '', state: '', pin_code: '' }, custom_fields: {},
            };
        },
        fromMember(m) {
            this.saved = m;
            this.savedName = m.full_name;
            this.photoUrl = m.photo?.url ?? null;
            return {
                ...Object.fromEntries(FIELDS.map((k) => [k, m[k] ?? ''])),
                department: m.department?.id ?? '', designation: m.designation?.id ?? '', reports_to: m.reports_to?.id ?? '', photo: m.photo?.id ?? null,
                address: { line: '', city: '', state: '', pin_code: '', ...(m.address ?? {}) }, custom_fields: { ...m.custom_fields },
            };
        },
        body() {
            const blank = (v) => (v === '' ? null : v);
            return {
                ...Object.fromEntries(FIELDS.map((k) => [k, blank(this.form[k])])),
                department: blank(this.form.department), designation: blank(this.form.designation), reports_to: blank(this.form.reports_to), photo: this.form.photo,
                address: Object.fromEntries(Object.entries(this.form.address).filter(([k]) => k !== 'state_name').map(([k, v]) => [k, blank(v)])),
                custom_fields: this.form.custom_fields,
            };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            try {
                const member = this.editing ? await updateStaff(this.id, this.body()) : await addStaff(this.body());
                notifySuccess(this.editing ? this.$t('staff.saved', { name: member.full_name }) : this.$t('staff.added', { name: member.full_name, code: member.employee_code }));
                this.$router.push({ name: 'staff-member', params: { id: member.id } });
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([f, m]) => [f, m[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
                window.scrollTo({ top: 0, behavior: 'smooth' });
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
