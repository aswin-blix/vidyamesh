<template>
    <section class="card mb-3" aria-labelledby="student-medical">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                <h2 id="student-medical" class="h5 mb-0 me-auto">{{ $t('students.medical.title') }}</h2>
                <button v-if="details && canEdit" type="button" class="btn btn-outline-primary btn-sm" @click="startEdit">{{ $t('students.medical.edit') }}</button>
            </div>
            <template v-if="!details">
                <p class="small text-body-secondary">{{ $t('students.medical.logged') }}</p>
                <button type="button" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="show">{{ $t('students.medical.show') }}</button>
                <p v-if="error" class="small text-danger mt-2 mb-0" role="alert">{{ error }}</p>
            </template>
            <dl v-else class="row mb-0">
                <template v-for="field in fields" :key="field">
                    <dt class="col-sm-4">{{ $t(`students.medical.fields.${field}`) }}</dt>
                    <dd class="col-sm-8 vm-prewrap">{{ details[field] || '—' }}</dd>
                </template>
            </dl>
        </div>

        <AppDrawer :open="form !== null" :title="$t('students.medical.editTitle', { name: studentName })" @close="form = null">
            <form v-if="form" id="medical-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <div v-for="field in fields" :key="field" class="mb-3">
                    <label :for="`medical-${field}`" class="form-label">{{ $t(`students.medical.fields.${field}`) }}</label>
                    <textarea :id="`medical-${field}`" v-model="form[field]" class="form-control" rows="2" maxlength="1000" :class="{ 'is-invalid': errors[field] }" />
                    <div class="form-text">{{ $t(`students.medical.hints.${field}`) }}</div>
                </div>
            </form>
            <template #footer>
                <button type="submit" form="medical-form" class="btn btn-primary" :disabled="busy">{{ $t('students.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </section>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchMedical, saveMedical } from '@/api/students';
import FormErrors from '@/components/form/FormErrors.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import { useSessionStore } from '@/stores/session';
import { notifySuccess } from '@/utils/notify';

const FIELDS = ['allergies', 'conditions', 'medications', 'vaccinations', 'doctor', 'emergency_contact'];

/**
 * A student's medical details (decision 95). They are fetched only when the person asks, because
 * every look is written to the audit log.
 */
export default {
    name: 'MedicalCard',
    components: { AppDrawer, FormErrors },
    props: {
        studentId: { type: String, required: true },
        studentName: { type: String, required: true },
    },
    data() {
        return { details: null, form: null, errors: {}, error: null, busy: false };
    },
    computed: {
        fields() {
            return FIELDS;
        },
        canEdit() {
            return useSessionStore().can('students.medical.edit');
        },
    },
    watch: {
        studentId() {
            this.details = null;
        },
    },
    methods: {
        async show() {
            this.busy = true;
            this.error = null;
            try {
                this.details = await fetchMedical(this.studentId);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.busy = false;
            }
        },
        startEdit() {
            this.errors = {};
            this.form = Object.fromEntries(FIELDS.map((f) => [f, this.details[f] ?? '']));
        },
        async save() {
            this.busy = true;
            this.errors = {};
            try {
                this.details = await saveMedical(this.studentId, Object.fromEntries(Object.entries(this.form).map(([k, v]) => [k, v.trim() || null])));
                this.form = null;
                notifySuccess(this.$t('students.medical.saved', { name: this.studentName }));
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([f, m]) => [f, m[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>

<style scoped>
.vm-prewrap {
    white-space: pre-wrap;
}
</style>
