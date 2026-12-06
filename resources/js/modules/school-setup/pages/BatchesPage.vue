<template>
    <div>
        <PageHeader :title="$t('batches.title')" :subtitle="$t('batches.intro')" />

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load(year)" />
        <EmptyState v-else-if="!years.length" icon="calendar" :title="$t('sections.noYears')" :text="$t('sections.noYearsHelp')" />
        <template v-else>
            <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
                <div class="me-auto" style="min-width: 12rem">
                    <SelectField :model-value="year" :label="$t('sections.year')" :options="yearOptions" @update:model-value="load" />
                </div>
                <template v-if="canManage && !yearClosed">
                    <button type="button" class="btn btn-primary mb-3" @click="startAdd">{{ $t('batches.add') }}</button>
                    <button v-if="otherYears.length" type="button" class="btn btn-outline-primary mb-3" @click="startCopy">{{ $t('sections.copy') }}</button>
                </template>
            </div>
            <p v-if="yearClosed" class="small text-body-secondary">{{ $t('batches.closedYear') }}</p>

            <EmptyState v-if="!batches.length" icon="layers" :title="$t('batches.empty')" :text="$t('batches.emptyHelp')" />
            <div v-else class="table-responsive">
                <table class="table vm-table align-middle">
                    <caption class="visually-hidden">{{ $t('batches.caption', { year: yearName }) }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('batches.name') }}</th>
                            <th scope="col">{{ $t('batches.kind') }}</th>
                            <th scope="col">{{ $t('batches.subject') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ $t('structure.actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="batch in batches" :key="batch.id" :class="{ 'text-body-secondary': batch.archived }">
                            <td>
                                <router-link v-if="canSeeMembers" :to="{ name: 'class-list-batch', params: { id: batch.id } }">{{ batch.name }}</router-link>
                                <template v-else>{{ batch.name }}</template>
                                <span v-if="batch.archived" class="badge text-bg-light ms-1">{{ $t('structure.archived') }}</span>
                            </td>
                            <td>{{ $t(`batches.kinds.${batch.kind}`) }}</td>
                            <td>{{ batch.subject?.name || '—' }}</td>
                            <td class="text-end text-nowrap">
                                <template v-if="!yearClosed">
                                    <template v-if="!batch.archived">
                                        <button v-if="canManage" type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('structure.edit')}: ${batch.name}`" @click="startEdit(batch)">{{ $t('structure.edit') }}</button>
                                        <button v-if="canArchive" type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('structure.archive')}: ${batch.name}`" :disabled="busy" @click="archive(batch)">{{ $t('structure.archive') }}</button>
                                    </template>
                                    <button v-else-if="canArchive" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('structure.restore')}: ${batch.name}`" :disabled="busy" @click="restore(batch)">{{ $t('structure.restore') }}</button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <AppDrawer :open="form !== null" :title="form?.id ? $t('structure.editTitle', { name: form.savedName }) : $t('batches.addTitle', { year: yearName })" @close="form = null">
            <form v-if="form" id="batch-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <TextField v-model="form.name" :label="$t('batches.name')" :maxlength="80" :error="errors.name" required />
                <SelectField v-model="form.kind" :label="$t('batches.kind')" :options="kindOptions" :placeholder="$t('batches.chooseKind')" :error="errors.kind" required />
                <SelectField v-model="form.subject_id" :label="$t('batches.subject')" :options="subjectOptions" :hint="$t('batches.subjectHint')" :error="errors.subject_id" :required="needsSubject" />
            </form>
            <template #footer>
                <button type="submit" form="batch-form" class="btn btn-primary" :disabled="busy">{{ $t('structure.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="copy !== null" :title="$t('batches.copyTitle', { year: yearName })" @close="copy = null">
            <form v-if="copy" id="copy-batches-form" novalidate @submit.prevent="copyBatches">
                <p class="small text-body-secondary">{{ $t('batches.copyHelp') }}</p>
                <FormErrors :errors="errors" />
                <SelectField v-model="copy.from" :label="$t('sections.copyFrom')" :options="otherYears" :error="errors.from" required />
            </form>
            <template #footer>
                <button type="submit" form="copy-batches-form" class="btn btn-primary" :disabled="busy">{{ $t('sections.copy') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="copy = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { addBatch, archiveBatch, copyBatches, fetchBatches, fetchStructureList, restoreBatch, updateBatch } from '@/api/structure';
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

const KINDS = ['language', 'elective', 'club', 'remedial', 'foundation'];

/**
 * Settings → Batches: the groups of students that cut across sections in a year (decision 85),
 * such as a second-language group, an elective, a club or a foundation class. A language or
 * elective batch names its subject. Who is in each batch is on its own page, from Class lists (decision 92).
 */
export default {
    name: 'BatchesPage',
    components: { AppDrawer, AppModal, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return { year: null, years: [], batches: [], subjects: [], loading: true, error: null, form: null, copy: null, errors: {}, busy: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('school.structure.manage');
        },
        canArchive() {
            return useSessionStore().can('school.structure.archive');
        },
        canSeeMembers() {
            return useSessionStore().can('students.profile.view');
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
        kindOptions() {
            return KINDS.map((kind) => ({ value: kind, label: this.$t(`batches.kinds.${kind}`) }));
        },
        /** A subject is not archived while a batch of an open year uses it, so the active ones are enough. */
        subjectOptions() {
            return [{ value: '', label: this.$t('batches.noSubject') }, ...this.subjects.map((s) => ({ value: s.id, label: s.name }))];
        },
        needsSubject() {
            return ['language', 'elective'].includes(this.form?.kind);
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
                const [result, subjects] = await Promise.all([fetchBatches(year), fetchStructureList('subjects')]);
                this.batches = result.data;
                this.year = result.meta.year;
                this.years = result.meta.years;
                this.subjects = subjects.data.filter((s) => !s.archived);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startAdd() {
            this.errors = {};
            this.form = { id: null, name: '', kind: '', subject_id: '' };
        },
        startEdit(batch) {
            this.errors = {};
            this.form = { id: batch.id, savedName: batch.name, name: batch.name, kind: batch.kind, subject_id: batch.subject?.id ?? '' };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { form } = this;
            const body = { name: form.name, kind: form.kind, subject_id: form.subject_id || null };
            try {
                if (form.id) {
                    await updateBatch(form.id, body);
                    notifySuccess(this.$t('structure.saved', { name: form.name }));
                } else {
                    await addBatch(this.year, body);
                    notifySuccess(this.$t('batches.added', { name: form.name }));
                }
                this.form = null;
                await this.load(this.year);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startCopy() {
            this.errors = {};
            this.copy = { from: this.otherYears[0]?.value ?? '' };
        },
        async copyBatches() {
            this.busy = true;
            this.errors = {};
            try {
                const result = await copyBatches(this.year, this.copy.from);
                this.copy = null;
                notifySuccess(this.$t('batches.copied', { added: result.added, skipped: result.skipped }));
                await this.load(this.year);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async change(batch, call, done, question) {
            if (question && !(await confirmAction(question))) return;
            this.busy = true;
            try {
                await call(batch.id);
                notifySuccess(this.$t(done, { name: batch.name }));
                await this.load(this.year);
            } catch (error) {
                notifyError(Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        archive(batch) {
            return this.change(batch, archiveBatch, 'structure.archivedDone', {
                title: this.$t('structure.archiveTitle', { name: batch.name }),
                message: this.$t('batches.archiveMessage'),
                confirmLabel: this.$t('structure.archive'),
                danger: true,
            });
        },
        restore(batch) {
            return this.change(batch, restoreBatch, 'structure.restoredDone', null);
        },
    },
};
</script>
