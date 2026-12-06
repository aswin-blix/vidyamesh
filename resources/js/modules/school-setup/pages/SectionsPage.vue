<template>
    <div>
        <PageHeader :title="$t('sections.title')" :subtitle="$t('sections.intro')">
            <template #actions>
                <RouterLink v-if="$route.query.from === 'setup'" :to="{ name: 'setup' }" class="btn btn-outline-secondary">{{ $t('setup.back') }}</RouterLink>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load(year)" />
        <EmptyState v-else-if="!years.length" icon="calendar" :title="$t('sections.noYears')" :text="$t('sections.noYearsHelp')" />
        <template v-else>
            <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
                <div class="me-auto" style="min-width: 12rem">
                    <SelectField :model-value="year" :label="$t('sections.year')" :options="yearOptions" @update:model-value="load" />
                </div>
                <template v-if="canManage && !yearClosed">
                    <button v-if="classes.length" type="button" class="btn btn-primary mb-3" @click="startAdd">{{ $t('sections.add') }}</button>
                    <button v-if="otherYears.length" type="button" class="btn btn-outline-primary mb-3" @click="startCopy">{{ $t('sections.copy') }}</button>
                </template>
            </div>
            <p v-if="yearClosed" class="small text-body-secondary">{{ $t('sections.closedYear') }}</p>

            <EmptyState v-if="!sections.length" icon="grid" :title="$t('sections.empty')" :text="$t(classes.length ? 'sections.emptyHelp' : 'sections.noClassesHelp')" />
            <div v-else class="table-responsive">
                <table class="table vm-table align-middle">
                    <caption class="visually-hidden">{{ $t('sections.caption', { year: yearName }) }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('sections.section') }}</th>
                            <th scope="col">{{ $t('sections.shift') }}</th>
                            <th scope="col">{{ $t('sections.medium') }}</th>
                            <th scope="col">{{ $t('sections.capacity') }}</th>
                            <th scope="col">{{ $t('sections.room') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ $t('structure.actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="section in sections" :key="section.id" :class="{ 'text-body-secondary': section.archived }">
                            <td>
                                {{ section.label }}
                                <span v-if="section.archived" class="badge text-bg-light ms-1">{{ $t('structure.archived') }}</span>
                            </td>
                            <td>{{ section.shift?.name || '—' }}</td>
                            <td>{{ $t(`sections.mediums.${section.medium}`) }}</td>
                            <td>{{ section.capacity ?? '—' }}</td>
                            <td>{{ section.room?.name || '—' }}</td>
                            <td class="text-end text-nowrap">
                                <template v-if="!yearClosed">
                                    <template v-if="!section.archived">
                                        <button v-if="canManage" type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('structure.edit')}: ${section.label}`" @click="startEdit(section)">{{ $t('structure.edit') }}</button>
                                        <button v-if="canArchive" type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('structure.archive')}: ${section.label}`" :disabled="busy" @click="archive(section)">{{ $t('structure.archive') }}</button>
                                    </template>
                                    <button v-else-if="canArchive" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('structure.restore')}: ${section.label}`" :disabled="busy" @click="restore(section)">{{ $t('structure.restore') }}</button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <AppDrawer :open="form !== null" :title="form?.id ? $t('structure.editTitle', { name: form.savedLabel }) : $t('sections.addTitle', { year: yearName })" @close="form = null">
            <form v-if="form" id="section-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <template v-if="!form.id">
                    <SelectField v-model="form.school_class_id" :label="$t('sections.class')" :options="classOptions" :placeholder="$t('sections.chooseClass')" :error="errors.school_class_id" required />
                    <TextField v-model="form.names" :label="$t('sections.names')" :hint="$t('sections.namesHint')" :error="namesError" required />
                </template>
                <TextField v-else v-model="form.name" :label="$t('sections.name')" :maxlength="20" :error="errors.name" required />
                <SelectField v-if="streamsAllowed" v-model="form.stream_id" :label="$t('sections.stream')" :options="optional(streams)" :error="errors.stream_id" />
                <SelectField v-if="shifts.length" v-model="form.shift_id" :label="$t('sections.shift')" :options="optional(shifts)" :error="errors.shift_id" />
                <SelectField v-model="form.medium" :label="$t('sections.medium')" :options="mediumOptions" :error="errors.medium" required />
                <TextField v-model="form.capacity" :label="$t('sections.capacity')" type="number" inputmode="numeric" :hint="$t('sections.capacityHint')" :error="errors.capacity" />
                <SelectField v-if="rooms.length" v-model="form.room_id" :label="$t('sections.room')" :options="optional(rooms)" :hint="form.id ? null : $t('sections.roomHint')" :error="errors.room_id" />
            </form>
            <template #footer>
                <button type="submit" form="section-form" class="btn btn-primary" :disabled="busy">{{ $t('structure.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="copy !== null" :title="$t('sections.copyTitle', { year: yearName })" @close="copy = null">
            <form v-if="copy" id="copy-form" novalidate @submit.prevent="copySections">
                <p class="small text-body-secondary">{{ $t('sections.copyHelp') }}</p>
                <FormErrors :errors="errors" />
                <SelectField v-model="copy.from" :label="$t('sections.copyFrom')" :options="otherYears" :error="errors.from" required />
            </form>
            <template #footer>
                <button type="submit" form="copy-form" class="btn btn-primary" :disabled="busy">{{ $t('sections.copy') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="copy = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { addSections, archiveSection, copySections, fetchSections, fetchStructureList, restoreSection, updateSection } from '@/api/structure';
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

const active = (items) => items.filter((i) => !i.archived);

/**
 * Settings → Sections: the sections of each academic year (decision 85), built from the
 * school's classes, streams, shifts and rooms. Several sections of a class are added at once;
 * last year's can be copied in. A closed year's sections only show.
 */
export default {
    name: 'SectionsPage',
    components: { AppDrawer, AppModal, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return { year: null, years: [], mediums: [], sections: [], classes: [], streams: [], shifts: [], rooms: [], loading: true, error: null, form: null, copy: null, errors: {}, busy: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('school.structure.manage');
        },
        canArchive() {
            return useSessionStore().can('school.structure.archive');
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
        classOptions() {
            return this.classes.map((c) => ({ value: c.id, label: c.name }));
        },
        mediumOptions() {
            return this.mediums.map((code) => ({ value: code, label: this.$t(`sections.mediums.${code}`) }));
        },
        /** Streams are for the senior secondary classes only. */
        streamsAllowed() {
            if (!this.streams.length || !this.form) return false;
            const classId = this.form.id ? this.form.classId : this.form.school_class_id;
            return this.classes.find((c) => c.id === classId)?.stage === 'senior_secondary';
        },
        namesError() {
            return this.errors.names || Object.entries(this.errors).find(([key]) => key.startsWith('names.'))?.[1] || null;
        },
    },
    created() {
        this.load(null);
    },
    methods: {
        optional(items) {
            return [{ value: '', label: this.$t('sections.none') }, ...items.map((i) => ({ value: i.id, label: i.name }))];
        },
        async load(year) {
            this.loading = true;
            this.error = null;
            try {
                const [result, classes, streams, shifts, rooms] = await Promise.all([
                    fetchSections(year),
                    ...['classes', 'streams', 'shifts', 'rooms'].map((list) => fetchStructureList(list)),
                ]);
                this.sections = result.data;
                this.year = result.meta.year;
                this.years = result.meta.years;
                this.mediums = result.meta.mediums;
                [this.classes, this.streams, this.shifts, this.rooms] = [classes, streams, shifts, rooms].map((r) => active(r.data));
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startAdd() {
            this.errors = {};
            const last = this.sections[this.sections.length - 1];
            this.form = { id: null, school_class_id: '', names: '', stream_id: '', shift_id: last?.shift?.id ?? '', medium: last?.medium ?? 'en', capacity: '', room_id: '' };
        },
        startEdit(section) {
            this.errors = {};
            this.form = {
                id: section.id, savedLabel: section.label, classId: section.class.id, name: section.name,
                stream_id: section.stream?.id ?? '', shift_id: section.shift?.id ?? '', medium: section.medium, capacity: section.capacity ?? '', room_id: section.room?.id ?? '',
            };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { form } = this;
            const body = {
                stream_id: this.streamsAllowed ? form.stream_id || null : null,
                shift_id: form.shift_id || null,
                medium: form.medium,
                capacity: form.capacity === '' ? null : form.capacity,
                room_id: form.room_id || null,
            };
            try {
                if (form.id) {
                    await updateSection(form.id, { ...body, name: form.name });
                    notifySuccess(this.$t('structure.saved', { name: form.savedLabel }));
                } else {
                    const added = await addSections(this.year, { ...body, school_class_id: form.school_class_id, names: form.names.split(',').map((n) => n.trim()).filter(Boolean) });
                    notifySuccess(this.$t('sections.added', { count: added.length }, added.length));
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
        async copySections() {
            this.busy = true;
            this.errors = {};
            try {
                const result = await copySections(this.year, this.copy.from);
                this.copy = null;
                notifySuccess(this.$t('sections.copied', { added: result.added, skipped: result.skipped }));
                await this.load(this.year);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async change(section, call, done, question) {
            if (question && !(await confirmAction(question))) return;
            this.busy = true;
            try {
                await call(section.id);
                notifySuccess(this.$t(done, { name: section.label }));
                await this.load(this.year);
            } catch (error) {
                notifyError(Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        archive(section) {
            return this.change(section, archiveSection, 'structure.archivedDone', {
                title: this.$t('structure.archiveTitle', { name: section.label }),
                message: this.$t('sections.archiveMessage'),
                confirmLabel: this.$t('structure.archive'),
                danger: true,
            });
        },
        restore(section) {
            return this.change(section, restoreSection, 'structure.restoredDone', null);
        },
    },
};
</script>
