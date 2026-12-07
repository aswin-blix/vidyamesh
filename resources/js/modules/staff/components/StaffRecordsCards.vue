<template>
    <div>
        <section v-for="kind in ['qualifications', 'documents']" :key="kind" class="card mb-3" :aria-labelledby="`staff-${kind}`">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <h2 :id="`staff-${kind}`" class="h5 mb-0 me-auto">{{ $t(`staff.records.${kind}.title`) }}</h2>
                    <button v-if="canEdit" type="button" class="btn btn-outline-primary btn-sm" @click="startAdd(kind)">{{ $t(`staff.records.${kind}.add`) }}</button>
                </div>
                <LoadingState v-if="!records && !error" :rows="2" />
                <ErrorState v-else-if="!records" :message="error" @retry="load" />
                <template v-else>
                    <p v-if="kind === 'qualifications' && hours.length" class="small mb-2">
                        {{ $t('staff.records.trainingHours') }}
                        <span v-for="[year, total] in hours" :key="year" class="badge text-bg-light border me-1">{{ $t('staff.records.hoursIn', { year, hours: total }) }}</span>
                    </p>
                    <p v-if="!kept(kind).length" class="text-body-secondary mb-0">{{ $t(`staff.records.${kind}.none`) }}</p>
                    <ul v-else class="list-unstyled mb-0">
                        <li v-for="item in kept(kind)" :key="item.id" class="border-bottom py-2 d-flex flex-wrap align-items-start gap-2">
                            <div class="me-auto">
                                <a v-if="item.file?.url" :href="item.file.url" target="_blank" rel="noopener" class="fw-semibold">{{ name(kind, item) }}</a>
                                <span v-else class="fw-semibold">{{ name(kind, item) }}</span>
                                <span class="d-block small text-body-secondary">{{ detail(kind, item) }}</span>
                                <span v-if="item.expiry === 'expired'" class="badge text-bg-danger me-1">{{ $t('staff.records.expired', { date: formatDate(item.expires_on) }) }}</span>
                                <span v-else-if="item.expiry === 'expiring'" class="badge text-bg-warning me-1">{{ $t('staff.records.expiring', { date: formatDate(item.expires_on) }) }}</span>
                                <span v-else-if="item.expiry === 'valid'" class="badge text-bg-light border me-1">{{ $t('staff.records.validUntil', { date: formatDate(item.expires_on) }) }}</span>
                                <span v-if="item.verified_on" class="badge text-bg-success">{{ $t('students.documents.verifiedBy', { name: item.verified_by || '—', date: formatDate(item.verified_on) }) }}</span>
                                <span v-else-if="item.file" class="badge text-bg-warning">{{ $t('students.documents.notVerified') }}</span>
                            </div>
                            <div v-if="canEdit" class="text-nowrap">
                                <button v-if="!item.verified_on && item.file" type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('students.documents.verify')}: ${name(kind, item)}`" :disabled="busy" @click="verify(kind, item)">{{ $t('students.documents.verify') }}</button>
                                <button type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('students.documents.remove')}: ${name(kind, item)}`" @click="removing = { kind, item, reason: '' }">{{ $t('students.documents.remove') }}</button>
                            </div>
                        </li>
                    </ul>
                    <details v-if="removedOf(kind).length" class="mt-2">
                        <summary class="small">{{ $t('staff.records.removedCount', { count: removedOf(kind).length }, removedOf(kind).length) }}</summary>
                        <ul class="small mb-0 mt-1">
                            <li v-for="item in removedOf(kind)" :key="item.id">{{ $t('students.documents.removedLine', { name: name(kind, item), date: formatDate(item.removed_on), by: item.removed_by || '—', reason: item.removed_reason }) }}</li>
                        </ul>
                    </details>
                </template>
            </div>
        </section>

        <AppDrawer :open="form !== null" :title="form ? $t(`staff.records.${form.kind}.addTitle`, { name: staffName }) : ''" @close="form = null">
            <form v-if="form" id="staff-record-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <template v-if="form.kind === 'qualifications'">
                    <SelectField v-model="form.type" :label="$t('staff.records.kind')" :options="options('qualificationKinds', QUALIFICATION_KINDS)" :placeholder="$t('staff.choose')" :error="errors.kind" required />
                    <TextField v-model="form.title" :label="$t('staff.records.qualificationTitle')" :hint="$t(`staff.records.titleHints.${form.type || 'degree'}`)" :maxlength="120" :error="errors.title" required />
                    <TextField v-model="form.institution" :label="$t('staff.records.institution')" :maxlength="150" :error="errors.institution" />
                    <TextField v-model="form.year" :label="$t('staff.records.year')" :maxlength="4" inputmode="numeric" :error="errors.year" />
                    <TextField v-if="form.type === 'training'" v-model="form.hours" :label="$t('staff.records.hours')" :maxlength="5" inputmode="decimal" :error="errors.hours" required />
                </template>
                <template v-else>
                    <SelectField v-model="form.type" :label="$t('staff.records.kind')" :options="options('documentKinds', DOCUMENT_KINDS)" :placeholder="$t('staff.choose')" :error="errors.kind" required />
                    <TextField v-if="form.type === 'other'" v-model="form.title" :label="$t('students.documents.docTitle')" :maxlength="100" :error="errors.title" required />
                    <TextField v-model="form.number" :label="$t('students.documents.number')" :maxlength="50" :error="errors.number" />
                    <DateField v-model="form.expires_on" :label="$t('staff.records.expiresOn')" :hint="$t('staff.records.expiresHint')" :error="errors.expires_on" />
                </template>
                <FileUploader v-model="form.files" :label="$t('students.documents.file')" accept=".pdf,.jpg,.jpeg,.png,.webp" :max-bytes="5 * 1024 * 1024" :error="errors.file" />
            </form>
            <template #footer>
                <button type="submit" form="staff-record-form" class="btn btn-primary" :disabled="busy || (form?.kind === 'documents' && !form?.files.length)">{{ $t('staff.lists.add') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="removing !== null" :title="removing ? $t('students.documents.removeTitle', { name: name(removing.kind, removing.item) }) : ''" @close="removing = null">
            <form v-if="removing" id="staff-record-remove" novalidate @submit.prevent="remove">
                <FormErrors :errors="errors" />
                <TextField v-model="removing.reason" :label="$t('classLists.reason')" :maxlength="300" :error="errors.reason" required />
            </form>
            <template #footer>
                <button type="submit" form="staff-record-remove" class="btn btn-danger" :disabled="busy">{{ $t('students.documents.remove') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="removing = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { uploadFile } from '@/api/files';
import { addQualification, addStaffDocument, fetchStaffRecords, removeStaffRecord, verifyStaffRecord } from '@/api/staff';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FileUploader from '@/components/form/FileUploader.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppModal from '@/components/layout/AppModal.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import { DOCUMENT_KINDS, QUALIFICATION_KINDS } from '../staff';

/**
 * A member of staff's qualifications and documents (decision 101): added with a copy, verified
 * with the original, removed with a reason. Training hours are added up by year; documents show
 * whether they have run out or soon will.
 */
export default {
    name: 'StaffRecordsCards',
    components: { AppDrawer, AppModal, DateField, ErrorState, FileUploader, FormErrors, LoadingState, SelectField, TextField },
    props: {
        staffId: { type: String, required: true },
        staffName: { type: String, required: true },
        /** A relieved record no longer changes. */
        readOnly: { type: Boolean, default: false },
    },
    emits: ['changed'],
    data() {
        return { QUALIFICATION_KINDS, DOCUMENT_KINDS, records: null, error: null, errors: {}, form: null, removing: null, busy: false };
    },
    computed: {
        canEdit() {
            return !this.readOnly && useSessionStore().can('staff.profile.edit');
        },
        hours() {
            return Object.entries(this.records?.training_hours ?? {}).sort(([a], [b]) => b - a);
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        kept(kind) {
            return this.records[kind].filter((r) => !r.removed_on);
        },
        removedOf(kind) {
            return this.records[kind].filter((r) => r.removed_on);
        },
        options(group, values) {
            return values.map((v) => ({ value: v, label: this.$t(`staff.records.${group}.${v}`) }));
        },
        name(kind, item) {
            if (kind === 'qualifications') return item.title;
            return item.kind === 'other' ? item.title : this.$t(`staff.records.documentKinds.${item.kind}`);
        },
        detail(kind, item) {
            if (kind === 'documents') return item.number ? this.$t('students.documents.numberShown', { number: item.number }) : '';
            const parts = [this.$t(`staff.records.qualificationKinds.${item.kind}`), item.institution, item.year];
            if (item.hours) parts.push(this.$t('staff.records.hoursShown', { hours: item.hours }));
            return parts.filter(Boolean).join(' · ');
        },
        async load() {
            this.error = null;
            try {
                this.records = await fetchStaffRecords(this.staffId);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        startAdd(kind) {
            this.errors = {};
            this.form = { kind, type: '', title: '', institution: '', year: '', hours: '', number: '', expires_on: '', files: [] };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const f = this.form;
            const blank = (v) => (v === '' ? null : v);
            try {
                const file = f.files.length ? (await uploadFile('staff.document', f.files[0])).id : null;
                this.records = f.kind === 'qualifications'
                    ? await addQualification(this.staffId, { kind: f.type, title: f.title, institution: blank(f.institution), year: blank(f.year), hours: blank(f.hours), file })
                    : await addStaffDocument(this.staffId, { kind: f.type, title: blank(f.title), number: blank(f.number), expires_on: blank(f.expires_on), file });
                notifySuccess(this.$t('staff.records.added', { name: this.staffName }));
                this.$emit('changed');
                this.form = null;
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([k, m]) => [k, m[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
        async verify(kind, item) {
            this.busy = true;
            try {
                this.records = await verifyStaffRecord(kind, item.id);
                notifySuccess(this.$t('students.documents.verified', { name: this.name(kind, item) }));
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async remove() {
            this.busy = true;
            this.errors = {};
            const { kind, item, reason } = this.removing;
            try {
                this.records = await removeStaffRecord(kind, item.id, reason);
                notifySuccess(this.$t('students.documents.removedDone', { name: this.name(kind, item) }));
                this.removing = null;
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([k, m]) => [k, m[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
