<template>
    <div>
        <LoadingState v-if="!batch && !error" :rows="8" />
        <ErrorState v-else-if="!batch" :message="error" @retry="load" />
        <template v-else>
            <PageHeader :title="batch.name" :subtitle="subtitle">
                <template v-if="canChange" #actions>
                    <button v-if="batch.subject" type="button" class="btn btn-outline-primary" :disabled="busy" @click="addTakers">{{ $t('classLists.addTakers', { subject: batch.subject }) }}</button>
                    <button type="button" class="btn btn-primary" :disabled="busy" @click="startAdd">{{ $t('classLists.addStudents') }}</button>
                </template>
            </PageHeader>
            <p v-if="!batch.open" class="small text-body-secondary">{{ $t('classLists.batchClosed') }}</p>
            <p v-else-if="batch.subject" class="small text-body-secondary">{{ $t('classLists.batchSubjectHelp', { subject: batch.subject }) }}</p>

            <EmptyState v-if="!batch.members.length" icon="users" :title="$t('classLists.noMembers')" />
            <div v-else class="table-responsive">
                <table class="table vm-table align-middle">
                    <caption class="visually-hidden">{{ $t('classLists.membersCaption', { batch: batch.name }) }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('students.name') }}</th>
                            <th scope="col">{{ $t('students.section') }}</th>
                            <th scope="col" class="text-end">{{ $t('classLists.roll') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ $t('structure.actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="member in batch.members" :key="member.id">
                            <td><router-link :to="{ name: 'student', params: { id: member.student.id } }">{{ member.student.name }}</router-link></td>
                            <td>{{ member.section }}</td>
                            <td class="text-end">{{ member.roll_no ?? '—' }}</td>
                            <td class="text-end">
                                <button v-if="canChange" type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('classLists.remove')}: ${member.student.name}`" :disabled="busy" @click="remove(member)">{{ $t('classLists.remove') }}</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <AppDrawer :open="adding !== null" :title="$t('classLists.addStudentsTitle', { batch: batch?.name })" @close="adding = null">
            <form v-if="adding" id="batch-members-form" novalidate @submit.prevent="add">
                <FormErrors :errors="errors" />
                <SelectField :model-value="adding.section" :label="$t('students.section')" :options="sectionOptions" :placeholder="$t('classLists.chooseSection')" @update:model-value="chooseSection" />
                <LoadingState v-if="adding.loading" :rows="3" />
                <template v-else-if="adding.section">
                    <p v-if="!candidates.length" class="small text-body-secondary">{{ $t('classLists.noneToAdd') }}</p>
                    <fieldset v-else>
                        <legend class="form-label">{{ $t('classLists.chooseStudents') }}</legend>
                        <div class="d-flex gap-2 mb-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" @click="adding.ticked = candidates.map((c) => c.id)">{{ $t('usualPicker.all') }}</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" @click="adding.ticked = []">{{ $t('usualPicker.none') }}</button>
                        </div>
                        <div v-for="row in candidates" :key="row.id" class="form-check">
                            <input :id="`add-${row.id}`" v-model="adding.ticked" class="form-check-input" type="checkbox" :value="row.id">
                            <label class="form-check-label" :for="`add-${row.id}`">
                                {{ row.roll_no ? `${row.roll_no}. ` : '' }}{{ row.student.name }}
                                <span v-if="row.takes === false" class="small text-body-secondary">· {{ $t('classLists.doesNotTake', { subject: batch.subject }) }}</span>
                            </label>
                        </div>
                    </fieldset>
                </template>
            </form>
            <template #footer>
                <button type="submit" form="batch-members-form" class="btn btn-primary" :disabled="busy || !adding?.ticked.length">{{ $t('classLists.addCount', { count: adding?.ticked.length ?? 0 }, adding?.ticked.length ?? 0) }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="adding = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { addBatchMembers, addBatchTakers, fetchBatchMembers, fetchSectionList, removeBatchMember } from '@/api/students';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { notifyError, notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * A batch's members (decision 92): add students section by section, or everyone who takes the
 * batch's subject, and take students out. A language or elective batch takes only students who
 * take its subject.
 */
export default {
    name: 'BatchListPage',
    components: { AppDrawer, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return { batch: null, sections: [], error: null, errors: {}, adding: null, busy: false };
    },
    computed: {
        canChange() {
            return useSessionStore().can('students.enrollment.edit') && this.batch?.open;
        },
        subtitle() {
            const b = this.batch;
            return [this.$t(`batches.kinds.${b.kind}`), b.subject, b.year.name].filter(Boolean).join(' · ');
        },
        sectionOptions() {
            return this.sections.map((s) => ({ value: s.id, label: s.label }));
        },
        /** The chosen section's students not yet in the batch; for a subject batch, marked if they do not take it. */
        candidates() {
            const members = new Set(this.batch.members.map((m) => m.id));
            return (this.adding?.list?.students ?? []).filter((row) => !members.has(row.id)).map((row) => ({ ...row, takes: this.takes(row) }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.error = null;
            try {
                this.show(await fetchBatchMembers(this.id));
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        show(result) {
            this.batch = result.data;
            this.sections = result.meta.sections;
        },
        /** Whether the student takes the batch's subject, by the section's list and their choices; null if the batch has none. */
        takes(row) {
            const subject = this.batch.subject_id;
            if (!subject) return null;
            const { list } = this.adding;
            if (list.subjects.some((s) => s.id === subject)) return true;
            return list.groups.some((g) => row.choices[g.key] === subject);
        },
        startAdd() {
            this.errors = {};
            this.adding = { section: '', list: null, ticked: [], loading: false };
        },
        async chooseSection(section) {
            this.adding = { ...this.adding, section, list: null, ticked: [], loading: true };
            try {
                const result = await fetchSectionList(section);
                this.adding = { ...this.adding, list: result.data, loading: false };
                // Tick those who take the subject, or everyone if the batch has none.
                this.adding.ticked = this.candidates.filter((c) => c.takes !== false).map((c) => c.id);
            } catch (error) {
                this.adding = { ...this.adding, loading: false };
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            }
        },
        async add() {
            this.busy = true;
            this.errors = {};
            try {
                const result = await addBatchMembers(this.id, this.adding.ticked);
                this.adding = null;
                this.show(result);
                notifySuccess(this.$t('classLists.added', { count: result.meta.added }, result.meta.added));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async addTakers() {
            this.busy = true;
            try {
                const result = await addBatchTakers(this.id);
                this.show(result);
                notifySuccess(this.$t('classLists.added', { count: result.meta.added }, result.meta.added));
            } catch (error) {
                notifyError(Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async remove(member) {
            const ok = await confirmAction({
                title: this.$t('classLists.removeTitle', { name: member.student.name, batch: this.batch.name }),
                message: this.$t('classLists.removeMessage'),
                confirmLabel: this.$t('classLists.remove'),
                danger: true,
            });
            if (!ok) return;
            this.busy = true;
            try {
                this.show(await removeBatchMember(this.id, member.id));
                notifySuccess(this.$t('classLists.removed', { name: member.student.name }));
            } catch (error) {
                notifyError(Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
