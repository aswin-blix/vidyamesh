<template>
    <div>
        <PageHeader :title="$t('structure.title')" :subtitle="$t('structure.intro')">
            <template #actions>
                <RouterLink v-if="$route.query.from === 'setup'" :to="{ name: 'setup' }" class="btn btn-outline-secondary">{{ $t('setup.back') }}</RouterLink>
            </template>
        </PageHeader>

        <AppTabs v-model="tab" :tabs="tabs">
            <template #[tab]>
                <div v-if="canManage && !loading && !error" class="d-flex flex-wrap gap-2 mb-3">
                    <button type="button" class="btn btn-primary" @click="startItem(null)">{{ $t(`structure.${tab}.add`) }}</button>
                    <button v-if="tab === 'classes'" type="button" class="btn btn-outline-primary" @click="startPresets">{{ $t('structure.classes.addUsual') }}</button>
                    <button v-if="usualItems.length" type="button" class="btn btn-outline-primary" @click="startUsual">{{ $t(`structure.usual.${tab}.add`) }}</button>
                    <button v-if="tab === 'rooms'" type="button" class="btn btn-outline-primary" @click="startRooms">{{ $t('structure.rooms.addNumbered') }}</button>
                </div>

                <LoadingState v-if="loading" :rows="6" />
                <ErrorState v-else-if="error" :message="error" @retry="load" />
                <EmptyState v-else-if="!items.length" icon="grid" :title="$t(`structure.${tab}.empty`)" :text="$t(`structure.${tab}.emptyHelp`)" />
                <div v-else class="table-responsive">
                    <table class="table vm-table align-middle">
                        <caption class="visually-hidden">{{ $t(`structure.tabs.${tab}`) }}</caption>
                        <thead>
                            <tr>
                                <th v-for="column in columns" :key="column" scope="col">{{ $t(`structure.fields.${column}`) }}</th>
                                <th scope="col"><span class="visually-hidden">{{ $t('structure.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in items" :key="item.id" :class="{ 'text-body-secondary': item.archived }">
                                <td v-for="column in columns" :key="column">
                                    <template v-if="column === 'name'">
                                        {{ item.name }}
                                        <span v-if="item.archived" class="badge text-bg-light ms-1">{{ $t('structure.archived') }}</span>
                                    </template>
                                    <template v-else-if="column === 'colour'">
                                        <span class="d-inline-block rounded-circle border align-middle me-1" :style="{ width: '1rem', height: '1rem', background: item.colour }" aria-hidden="true" />
                                        {{ item.colour }}
                                    </template>
                                    <template v-else>{{ show(column, item) }}</template>
                                </td>
                                <td class="text-end text-nowrap">
                                    <template v-if="!item.archived">
                                        <button v-if="canManage" type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('structure.edit')}: ${item.name}`" @click="startItem(item)">{{ $t('structure.edit') }}</button>
                                        <button v-if="canArchive" type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('structure.archive')}: ${item.name}`" :disabled="busy" @click="archive(item)">{{ $t('structure.archive') }}</button>
                                    </template>
                                    <button v-else-if="canArchive" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('structure.restore')}: ${item.name}`" :disabled="busy" @click="restore(item)">{{ $t('structure.restore') }}</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </AppTabs>

        <AppDrawer :open="form !== null" :title="form?.id ? $t('structure.editTitle', { name: form.savedName }) : $t(`structure.${tab}.add`)" @close="form = null">
            <form v-if="form" id="structure-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <template v-for="field in fields" :key="field.key">
                    <SelectField
                        v-if="field.options"
                        v-model="form.values[field.key]"
                        :label="$t(`structure.fields.${field.key}`)"
                        :options="field.options()"
                        :hint="field.hint ? $t(field.hint) : null"
                        :error="errors[field.key]"
                        :required="field.required"
                    />
                    <TextField
                        v-else
                        v-model="form.values[field.key]"
                        :label="$t(`structure.fields.${field.key}`)"
                        :type="field.type || 'text'"
                        :inputmode="field.type === 'number' ? 'numeric' : null"
                        :maxlength="field.maxlength || null"
                        :hint="field.hint ? $t(field.hint) : null"
                        :error="errors[field.key]"
                        :required="field.required"
                    />
                </template>
            </form>
            <template #footer>
                <button type="submit" form="structure-form" class="btn btn-primary" :disabled="busy">{{ $t('structure.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="presets !== null" :title="$t('structure.classes.addUsual')" @close="presets = null">
            <form v-if="presets" id="presets-form" novalidate @submit.prevent="addPresets">
                <p class="small text-body-secondary">{{ $t('structure.classes.usualHelp') }}</p>
                <FormErrors :errors="errors" />
                <SelectField v-model="presets.from" :label="$t('structure.classes.from')" :options="presetOptions" :error="errors.from" required />
                <SelectField v-model="presets.to" :label="$t('structure.classes.to')" :options="presetOptions" :error="errors.to" required />
            </form>
            <template #footer>
                <button type="submit" form="presets-form" class="btn btn-primary" :disabled="busy">{{ $t('structure.classes.addThese') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="presets = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>

        <UsualPicker
            :open="usual !== null"
            :title="usual ? $t(`structure.usual.${usual}.add`) : ''"
            :help="usual ? $t(`structure.usual.${usual}.help`) : ''"
            :items="usualItems"
            :busy="busy"
            :errors="errors"
            @add="addUsual"
            @close="usual = null"
        >
            <template v-if="usualSets.length > 1" #before>
                <SelectField v-model="usualSet" :label="$t('structure.usual.set')" :options="usualSets.map((s) => ({ value: s.key, label: $t(`structure.usual.sets.${s.key}`) }))" />
            </template>
        </UsualPicker>

        <AppModal :open="rooms !== null" :title="$t('structure.rooms.addNumbered')" @close="rooms = null">
            <form v-if="rooms" id="rooms-form" novalidate @submit.prevent="addRooms">
                <p class="small text-body-secondary">{{ $t('structure.rooms.numberedHelp') }}</p>
                <FormErrors :errors="errors" />
                <TextField v-model="rooms.pattern" :label="$t('structure.rooms.pattern')" :hint="$t('structure.rooms.patternHint')" :maxlength="40" :error="errors.pattern" required />
                <div class="row g-2">
                    <div class="col">
                        <TextField v-model="rooms.from" :label="$t('structure.rooms.from')" type="number" inputmode="numeric" :error="errors.from" required />
                    </div>
                    <div class="col">
                        <TextField v-model="rooms.to" :label="$t('structure.rooms.to')" type="number" inputmode="numeric" :error="errors.to" required />
                    </div>
                </div>
                <SelectField v-model="rooms.kind" :label="$t('structure.fields.kind')" :options="roomKinds" :error="errors.kind" required />
                <TextField v-model="rooms.capacity" :label="$t('structure.fields.capacity')" type="number" inputmode="numeric" :error="errors.capacity" />
                <p v-if="roomsPreview" class="small mb-0">{{ roomsPreview }}</p>
            </form>
            <template #footer>
                <button type="submit" form="rooms-form" class="btn btn-primary" :disabled="busy">{{ $t('structure.rooms.addThese') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="rooms = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { addClassPresets, addNumberedRooms, addUsualItems, archiveStructureItem, createStructureItem, fetchStructureList, restoreStructureItem, updateStructureItem } from '@/api/structure';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppModal from '@/components/layout/AppModal.vue';
import AppTabs from '@/components/layout/AppTabs.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { notifyError, notifySuccess } from '@/utils/notify';
import UsualPicker from '../components/UsualPicker.vue';

const LISTS = ['classes', 'streams', 'shifts', 'houses', 'rooms', 'subjects'];

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * Settings → Classes and rooms: the school's own lists for its academic structure
 * (decision 85): classes, streams, shifts, houses, rooms and subjects. Nothing is deleted; an item is
 * archived and can be brought back.
 */
export default {
    name: 'StructurePage',
    components: { AppDrawer, AppModal, AppTabs, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField, UsualPicker },
    data() {
        return { tab: LISTS.includes(this.$route.query.tab) ? this.$route.query.tab : 'classes', items: [], meta: {}, loading: true, error: null, form: null, presets: null, usual: null, usualSet: 'general', rooms: null, errors: {}, busy: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('school.structure.manage');
        },
        canArchive() {
            return useSessionStore().can('school.structure.archive');
        },
        tabs() {
            return LISTS.map((key) => ({ key, label: this.$t(`structure.tabs.${key}`) }));
        },
        /** What each list's form asks for, in order. */
        fields() {
            const options = (values, prefix) => () => values.map((value) => ({ value, label: this.$t(`${prefix}.${value}`) }));
            return {
                classes: [
                    { key: 'name', required: true, maxlength: 50, hint: 'structure.classes.nameHint' },
                    { key: 'code', required: true, maxlength: 10, hint: 'structure.classes.codeHint' },
                    { key: 'stage', required: true, options: options(['pre_primary', 'primary', 'middle', 'secondary', 'senior_secondary'], 'structure.stages') },
                    { key: 'level', required: true, type: 'number', hint: 'structure.classes.levelHint' },
                    { key: 'next_class_id', options: () => this.nextClassOptions, hint: 'structure.classes.nextHint' },
                ],
                streams: [
                    { key: 'name', required: true, maxlength: 50 },
                    { key: 'code', maxlength: 10 },
                ],
                shifts: [
                    { key: 'name', required: true, maxlength: 50 },
                    { key: 'starts_at', required: true, type: 'time' },
                    { key: 'ends_at', required: true, type: 'time' },
                    { key: 'attendance_cutoff_at', type: 'time', hint: 'structure.shifts.cutoffHint' },
                ],
                houses: [
                    { key: 'name', required: true, maxlength: 50 },
                    { key: 'colour', required: true, type: 'color' },
                ],
                rooms: [
                    { key: 'name', required: true, maxlength: 50 },
                    { key: 'kind', required: true, options: options(['classroom', 'lab', 'hall'], 'structure.kinds') },
                    { key: 'capacity', type: 'number' },
                ],
                subjects: [
                    { key: 'name', required: true, maxlength: 80 },
                    { key: 'name_local', maxlength: 80, hint: 'structure.subjects.localHint' },
                    { key: 'code', maxlength: 10 },
                    { key: 'board_code', maxlength: 10, hint: 'structure.subjects.boardHint' },
                    { key: 'kind', required: true, options: options(['scholastic', 'language', 'co_scholastic', 'activity'], 'structure.subjectKinds') },
                ],
            }[this.tab];
        },
        columns() {
            return {
                classes: ['name', 'code', 'stage', 'next_class_id'],
                streams: ['name', 'code'],
                shifts: ['name', 'starts_at', 'ends_at', 'attendance_cutoff_at'],
                houses: ['name', 'colour'],
                rooms: ['name', 'kind', 'capacity'],
                subjects: ['name', 'name_local', 'code', 'kind'],
            }[this.tab];
        },
        nextClassOptions() {
            const others = this.items.filter((c) => !c.archived && c.id !== this.form?.id);
            return [{ value: '', label: this.$t('structure.classes.noNext') }, ...others.map((c) => ({ value: c.id, label: c.name }))];
        },
        /** The sets of usual items of this list (decision 91): one, or for subjects also CBSE's. */
        usualSets() {
            return this.meta.usual || [];
        },
        /** The chosen set's items, as the picker shows them. */
        usualItems() {
            const set = this.usualSets.find((s) => s.key === this.usualSet) ?? this.usualSets[0];
            return (set?.items ?? []).map((item) => ({
                key: item.key,
                label: item.name,
                detail: this.usualDetail(item),
                colour: item.colour || null,
                group: item.stage ? this.$t(`structure.usual.stages.${item.stage}`) : (item.kind ? this.$t(`structure.subjectKinds.${item.kind}`) : null),
                taken: item.taken,
                fills: item.fills,
            }));
        },
        roomKinds() {
            return ['classroom', 'lab', 'hall'].map((value) => ({ value, label: this.$t(`structure.kinds.${value}`) }));
        },
        /** The first and last names the run will give, as the school typed it. */
        roomsPreview() {
            const { pattern, from, to } = this.rooms ?? {};
            if (from === '' || to === '' || from === null || to === null) return null;
            const [low, high] = [Number(from), Number(to)].sort((a, b) => a - b);
            if (!Number.isInteger(low) || !Number.isInteger(high) || (pattern ?? '').split('#').length !== 2) return null;
            const name = (n) => pattern.replace('#', n);
            return this.$t('structure.rooms.preview', { first: name(low), last: name(high), count: high - low + 1 }, high - low + 1);
        },
        presetOptions() {
            return (this.meta.presets || []).map((p) => ({ value: p.code, label: p.name }));
        },
    },
    watch: {
        tab(tab) {
            this.$router.replace({ query: { ...this.$route.query, tab } });
            this.load();
        },
    },
    created() {
        this.load();
    },
    methods: {
        show(column, item) {
            const value = item[column];
            if (column === 'stage') return this.$t(`structure.stages.${value}`);
            if (column === 'kind') return this.$t(this.tab === 'subjects' ? `structure.subjectKinds.${value}` : `structure.kinds.${value}`);
            if (column === 'next_class_id') return item.next_class_name || '—';
            return value === null || value === '' ? '—' : value;
        },
        async load() {
            this.loading = true;
            this.error = null;
            const list = this.tab;
            try {
                const result = await fetchStructureList(list);
                if (list !== this.tab) return;
                this.items = result.data;
                this.meta = result.meta;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startItem(item) {
            this.errors = {};
            const values = Object.fromEntries(this.fields.map((f) => [f.key, item ? (item[f.key] ?? '') : '']));
            if (!item && this.tab === 'houses') values.colour = '#1976d2';
            if (!item && this.tab === 'rooms') values.kind = 'classroom';
            if (!item && this.tab === 'subjects') values.kind = 'scholastic';
            this.form = { id: item?.id ?? null, savedName: item?.name, values };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { form, tab } = this;
            const body = Object.fromEntries(Object.entries(form.values).map(([key, value]) => [key, value === '' ? null : value]));
            try {
                if (form.id) {
                    await updateStructureItem(tab, form.id, body);
                } else {
                    await createStructureItem(tab, body);
                }
                this.form = null;
                notifySuccess(this.$t('structure.saved', { name: body.name }));
                await this.load();
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startPresets() {
            this.errors = {};
            this.presets = { from: 'LKG', to: '12' };
        },
        async addPresets() {
            this.busy = true;
            this.errors = {};
            try {
                const added = await addClassPresets(this.presets.from, this.presets.to);
                this.presets = null;
                notifySuccess(this.$t('structure.classes.usualAdded', { count: added.length }, added.length));
                await this.load();
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        usualDetail(item) {
            if (item.starts_at) return `${item.starts_at} – ${item.ends_at}`;
            if (item.board_code) return this.$t('structure.usual.withBoardCode', { code: item.code, board: item.board_code });
            return item.code || null;
        },
        startUsual() {
            this.errors = {};
            this.usualSet = 'general';
            this.usual = this.tab;
        },
        async addUsual(keys) {
            this.busy = true;
            this.errors = {};
            const list = this.usual;
            try {
                const { meta } = await addUsualItems(list, this.usualSet, keys);
                this.usual = null;
                const filled = meta.filled ? ` ${this.$t('structure.usual.filled', { count: meta.filled }, meta.filled)}` : '';
                notifySuccess(this.$t(`structure.usual.${list}.added`, { count: meta.added }, meta.added) + filled);
                await this.load();
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startRooms() {
            this.errors = {};
            this.rooms = { pattern: this.$t('structure.rooms.defaultPattern'), from: '101', to: '110', kind: 'classroom', capacity: '40' };
        },
        async addRooms() {
            this.busy = true;
            this.errors = {};
            const { pattern, from, to, kind, capacity } = this.rooms;
            try {
                const added = await addNumberedRooms({ pattern, from: Number(from), to: Number(to), kind, capacity: capacity === '' || capacity === null ? null : Number(capacity) });
                this.rooms = null;
                notifySuccess(this.$t('structure.rooms.numberedAdded', { count: added.length }, added.length));
                await this.load();
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async change(item, call, done, question) {
            if (question && !(await confirmAction(question))) return;
            this.busy = true;
            try {
                await call(this.tab, item.id);
                notifySuccess(this.$t(done, { name: item.name }));
                await this.load();
            } catch (error) {
                notifyError(Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        archive(item) {
            return this.change(item, archiveStructureItem, 'structure.archivedDone', {
                title: this.$t('structure.archiveTitle', { name: item.name }),
                message: this.$t('structure.archiveMessage'),
                confirmLabel: this.$t('structure.archive'),
                danger: true,
            });
        },
        restore(item) {
            return this.change(item, restoreStructureItem, 'structure.restoredDone', null);
        },
    },
};
</script>
