<template>
    <div>
        <PageHeader :title="$t('staff.lists.title')" :subtitle="$t('staff.lists.intro')" />

        <AppTabs v-model="list" :tabs="tabs">
            <template #[list]>
                <div v-if="canManage" class="d-flex flex-wrap align-items-end gap-2 mb-3">
                    <form class="d-flex align-items-end gap-2 flex-grow-1" novalidate @submit.prevent="add">
                        <TextField v-model="newName" class="flex-grow-1 mb-0" :label="$t(`staff.lists.new.${list}`)" :maxlength="80" :error="addError" />
                        <button type="submit" class="btn btn-primary mb-3" :disabled="busy || !newName.trim()">{{ $t('staff.lists.add') }}</button>
                    </form>
                    <button type="button" class="btn btn-outline-primary mb-3" :disabled="busy" @click="usualOpen = true">{{ $t(`staff.lists.usual.${list}`) }}</button>
                </div>

                <LoadingState v-if="loading" :rows="5" />
                <ErrorState v-else-if="error" :message="error" @retry="load" />
                <EmptyState v-else-if="!items.length" icon="layers" :title="$t(`staff.lists.empty.${list}`)" />
                <ul v-else class="list-group">
                    <li v-for="item in items" :key="item.id" class="list-group-item d-flex flex-wrap align-items-center gap-2">
                        <span class="flex-grow-1" :class="{ 'text-body-secondary': item.archived }">
                            {{ item.name }}
                            <span v-if="item.archived" class="badge text-bg-light border ms-1">{{ $t('staff.lists.archived') }}</span>
                        </span>
                        <small class="text-body-secondary">{{ $t('staff.lists.staffCount', { count: item.staff }, item.staff) }}</small>
                        <template v-if="canManage">
                            <button v-if="!item.archived" type="button" class="btn btn-link btn-sm" :aria-label="`${$t('staff.lists.rename')}: ${item.name}`" @click="startRename(item)">{{ $t('staff.lists.rename') }}</button>
                            <button type="button" class="btn btn-link btn-sm" :aria-label="`${item.archived ? $t('staff.lists.restore') : $t('staff.lists.archive')}: ${item.name}`" :disabled="busy" @click="toggle(item)">
                                {{ item.archived ? $t('staff.lists.restore') : $t('staff.lists.archive') }}
                            </button>
                        </template>
                    </li>
                </ul>
            </template>
        </AppTabs>

        <AppModal :open="!!renaming" :title="renaming ? $t('staff.lists.renameTitle', { name: renaming.item.name }) : ''" @close="renaming = null">
            <TextField v-if="renaming" v-model="renaming.name" :label="$t('staff.lists.name')" :maxlength="80" :error="renaming.error" required />
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="renaming = null">{{ $t('common.cancel') }}</button>
                <button type="button" class="btn btn-primary" :disabled="busy" @click="rename">{{ $t('staff.save') }}</button>
            </template>
        </AppModal>

        <UsualPicker
            :open="usualOpen"
            :title="$t(`staff.lists.usual.${list}`)"
            :help="$t('staff.lists.usualHelp')"
            :items="usual"
            :busy="busy"
            @add="addUsual"
            @close="usualOpen = false"
        />
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { addStaffListItem, addUsualStaffList, archiveStaffListItem, fetchStaffList, renameStaffListItem } from '@/api/staff';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import AppTabs from '@/components/layout/AppTabs.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import UsualPicker from '@/modules/school-setup/components/UsualPicker.vue';
import { useSessionStore } from '@/stores/session';
import { notifyError, notifySuccess } from '@/utils/notify';

/**
 * Settings → Departments and designations (decision 100). Archived, never deleted: those who
 * have one keep it, and it is not offered to anyone new. The usual ones are ticked in one step.
 */
export default {
    name: 'StaffListsPage',
    components: { AppModal, AppTabs, EmptyState, ErrorState, LoadingState, PageHeader, TextField, UsualPicker },
    data() {
        return { list: 'departments', items: [], usual: [], loading: true, error: null, busy: false, newName: '', addError: null, renaming: null, usualOpen: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('staff.department.manage');
        },
        tabs() {
            return ['departments', 'designations'].map((key) => ({ key, label: this.$t(`staff.lists.tabs.${key}`) }));
        },
    },
    watch: {
        list() {
            this.newName = '';
            this.addError = null;
            this.load();
        },
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchStaffList(this.list);
                this.items = result.data;
                this.usual = result.meta.usual;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        async add() {
            this.busy = true;
            this.addError = null;
            try {
                const item = await addStaffListItem(this.list, this.newName);
                notifySuccess(this.$t('staff.lists.added', { name: item.name }));
                this.newName = '';
                await this.load();
            } catch (error) {
                this.addError = errorMessage(error, 'name') || this.$t('errors.generic');
            } finally {
                this.busy = false;
            }
        },
        startRename(item) {
            this.renaming = { item, name: item.name, error: null };
        },
        async rename() {
            this.busy = true;
            try {
                await renameStaffListItem(this.list, this.renaming.item.id, this.renaming.name);
                this.renaming = null;
                await this.load();
            } catch (error) {
                this.renaming.error = errorMessage(error, 'name') || this.$t('errors.generic');
            } finally {
                this.busy = false;
            }
        },
        async toggle(item) {
            this.busy = true;
            try {
                await archiveStaffListItem(this.list, item.id, !item.archived);
                notifySuccess(this.$t(item.archived ? 'staff.lists.restored' : 'staff.lists.archivedDone', { name: item.name }));
                await this.load();
            } catch (error) {
                notifyError(errorMessage(error, 'name') || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async addUsual(keys) {
            this.busy = true;
            try {
                const result = await addUsualStaffList(this.list, keys);
                notifySuccess(this.$t('staff.lists.usualAdded', { count: result.meta.added }, result.meta.added));
                this.usualOpen = false;
                await this.load();
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
