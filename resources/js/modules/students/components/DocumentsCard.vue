<template>
    <section class="card mb-3" aria-labelledby="student-documents">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                <h2 id="student-documents" class="h5 mb-0 me-auto">{{ $t('students.documents.title') }}</h2>
                <button v-if="canEdit" type="button" class="btn btn-outline-primary btn-sm" @click="startAdd">{{ $t('students.documents.add') }}</button>
            </div>
            <LoadingState v-if="!documents && !error" :rows="2" />
            <ErrorState v-else-if="!documents" :message="error" @retry="load" />
            <template v-else>
                <p v-if="!kept.length" class="text-body-secondary mb-0">{{ $t('students.documents.none') }}</p>
                <ul v-else class="list-unstyled mb-0">
                    <li v-for="doc in kept" :key="doc.id" class="border-bottom py-2 d-flex flex-wrap align-items-start gap-2">
                        <div class="me-auto">
                            <a v-if="doc.file.url" :href="doc.file.url" target="_blank" rel="noopener" class="fw-semibold">{{ docName(doc) }}</a>
                            <span v-else class="fw-semibold">{{ docName(doc) }} <span class="small text-body-secondary">({{ $t('students.documents.scanning') }})</span></span>
                            <span v-if="doc.number" class="d-block small">{{ $t('students.documents.numberShown', { number: doc.number }) }}</span>
                            <span v-if="doc.verified_on" class="badge text-bg-success">{{ $t('students.documents.verifiedBy', { name: doc.verified_by || '—', date: formatDate(doc.verified_on) }) }}</span>
                            <span v-else class="badge text-bg-warning">{{ $t('students.documents.notVerified') }}</span>
                        </div>
                        <div v-if="canEdit" class="text-nowrap">
                            <button v-if="!doc.verified_on" type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('students.documents.verify')}: ${docName(doc)}`" :disabled="busy" @click="verify(doc)">{{ $t('students.documents.verify') }}</button>
                            <button type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('students.documents.remove')}: ${docName(doc)}`" @click="startRemove(doc)">{{ $t('students.documents.remove') }}</button>
                        </div>
                    </li>
                </ul>
                <details v-if="removed.length" class="mt-2">
                    <summary class="small">{{ $t('students.documents.removedCount', { count: removed.length }, removed.length) }}</summary>
                    <ul class="small mb-0 mt-1">
                        <li v-for="doc in removed" :key="doc.id">{{ $t('students.documents.removedLine', { name: docName(doc), date: formatDate(doc.removed_on), by: doc.removed_by || '—', reason: doc.removed_reason }) }}</li>
                    </ul>
                </details>
            </template>
        </div>

        <AppDrawer :open="form !== null" :title="$t('students.documents.addTitle', { name: studentName })" @close="form = null">
            <form v-if="form" id="document-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <SelectField v-model="form.kind" :label="$t('students.documents.kind')" :options="kindOptions" :placeholder="$t('students.documents.chooseKind')" :error="errors.kind" required />
                <TextField v-if="form.kind === 'other'" v-model="form.title" :label="$t('students.documents.docTitle')" :maxlength="100" :error="errors.title" required />
                <TextField v-model="form.number" :label="$t('students.documents.number')" :maxlength="50" :error="errors.number" />
                <FileUploader v-model="form.files" :label="$t('students.documents.file')" accept=".pdf,.jpg,.jpeg,.png,.webp" :max-bytes="5 * 1024 * 1024" :error="errors.file" />
            </form>
            <template #footer>
                <button type="submit" form="document-form" class="btn btn-primary" :disabled="busy || !form?.files.length">{{ busy ? $t('schoolSetup.branding.uploading') : $t('students.documents.addButton') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="removing !== null" :title="$t('students.documents.removeTitle', { name: removing ? docName(removing.doc) : '' })" @close="removing = null">
            <form v-if="removing" id="document-remove-form" novalidate @submit.prevent="remove">
                <p class="small text-body-secondary">{{ $t('students.documents.removeHelp') }}</p>
                <FormErrors :errors="errors" />
                <TextField v-model="removing.reason" :label="$t('classLists.reason')" :maxlength="300" :error="errors.reason" required />
            </form>
            <template #footer>
                <button type="submit" form="document-remove-form" class="btn btn-danger" :disabled="busy">{{ $t('students.documents.remove') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="removing = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </section>
</template>

<script>
import { errorMessage } from '@/api/client';
import { uploadFile } from '@/api/files';
import { addDocument, fetchDocuments, removeDocument, verifyDocument } from '@/api/students';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FileUploader from '@/components/form/FileUploader.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppModal from '@/components/layout/AppModal.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import { DOCUMENT_KINDS } from '../students';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/** Copies of a student's certificates (decision 95): added with the file, verified against the original, removed with a reason. */
export default {
    name: 'DocumentsCard',
    components: { AppDrawer, AppModal, ErrorState, FileUploader, FormErrors, LoadingState, SelectField, TextField },
    props: {
        studentId: { type: String, required: true },
        studentName: { type: String, required: true },
    },
    data() {
        return { documents: null, error: null, errors: {}, form: null, removing: null, busy: false };
    },
    computed: {
        canEdit() {
            return useSessionStore().can('students.profile.edit');
        },
        kept() {
            return this.documents.filter((d) => !d.removed_on);
        },
        removed() {
            return this.documents.filter((d) => d.removed_on);
        },
        kindOptions() {
            return DOCUMENT_KINDS.map((k) => ({ value: k, label: this.$t(`students.documents.kinds.${k}`) }));
        },
    },
    watch: {
        studentId() {
            this.load();
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        docName(doc) {
            return doc.kind === 'other' ? doc.title : this.$t(`students.documents.kinds.${doc.kind}`);
        },
        async load() {
            this.error = null;
            try {
                this.documents = await fetchDocuments(this.studentId);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        startAdd() {
            this.errors = {};
            this.form = { kind: '', title: '', number: '', files: [] };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { form } = this;
            try {
                const stored = await uploadFile('students.document', form.files[0]);
                this.documents = await addDocument(this.studentId, { kind: form.kind, title: form.title || null, number: form.number || null, file: stored.id });
                notifySuccess(this.$t('students.documents.added', { name: this.studentName }));
                this.form = null;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async verify(doc) {
            this.busy = true;
            try {
                this.documents = await verifyDocument(doc.id);
                notifySuccess(this.$t('students.documents.verified', { name: this.docName(doc) }));
            } catch (error) {
                notifyError(Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startRemove(doc) {
            this.errors = {};
            this.removing = { doc, reason: '' };
        },
        async remove() {
            this.busy = true;
            this.errors = {};
            try {
                this.documents = await removeDocument(this.removing.doc.id, this.removing.reason);
                notifySuccess(this.$t('students.documents.removedDone', { name: this.docName(this.removing.doc) }));
                this.removing = null;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
