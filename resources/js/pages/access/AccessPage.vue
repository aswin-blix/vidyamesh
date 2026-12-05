<template>
    <div>
        <PageHeader :title="$t('access.title')" :subtitle="$t('access.intro')">
            <template v-if="tab === 'roles'" #actions>
                <button v-can="'access.role.manage'" type="button" class="btn btn-primary btn-sm" :disabled="editing !== null || loading" @click="editing = 'new'">
                    {{ $t('access.roles.new') }}
                </button>
            </template>
        </PageHeader>

        <AppTabs v-model="tab" :tabs="tabs">
            <!-- Roles -->
            <template #roles>
                <LoadingState v-if="loading" />
                <ErrorState v-else-if="error" :message="error" @retry="load" />
                <template v-else>
                    <div v-if="editing === 'new'" class="card card-body mb-3">
                        <RoleEditor :permissions="permissions" @saved="roleSaved" @cancel="editing = null" />
                    </div>
                    <ul class="list-group">
                        <li v-for="role in roles" :key="role.id" class="list-group-item">
                            <RoleEditor
                                v-if="editing === role.id"
                                :role="role"
                                :permissions="permissions"
                                @saved="roleSaved"
                                @deleted="roleDeleted"
                                @cancel="editing = null"
                            />
                            <div v-else class="d-flex justify-content-between align-items-start gap-3">
                                <div>
                                    <div class="fw-semibold">
                                        {{ role.name }}
                                        <span v-if="role.level !== scope" class="badge text-bg-light border ms-1">{{ $t('access.roles.fromOrganization') }}</span>
                                        <span v-if="role.requires_two_factor" class="badge text-bg-info ms-1">{{ $t('access.roles.twoFactorBadge') }}</span>
                                    </div>
                                    <small class="text-body-secondary d-block">{{ role.description }}</small>
                                    <small class="text-body-secondary">
                                        {{ $t('access.roles.members', { count: role.members }, role.members) }} ·
                                        {{ role.permissions.length ? permissionLabels(role.permissions) : $t('access.roles.noPermissions') }}
                                    </small>
                                </div>
                                <button v-if="role.can_edit" type="button" class="btn btn-outline-primary btn-sm" :disabled="editing !== null" @click="editing = role.id">
                                    {{ $t('access.edit') }}
                                </button>
                            </div>
                        </li>
                    </ul>
                </template>
            </template>

            <!-- People and their roles -->
            <template #people>
                <p class="text-body-secondary small">{{ $t('access.people.help') }}</p>
                <DataTable
                    :columns="memberColumns"
                    :rows="members"
                    :total="membersTotal"
                    :page="query.page"
                    :per-page="query.perPage"
                    :sort="query.sort"
                    :loading="membersLoading"
                    :error="membersError"
                    :caption="$t('access.tabs.people')"
                    storage-key="access.people"
                    @update:page="setPage"
                    @update:sort="setSort"
                    @retry="loadMembers"
                >
                    <template #filters>
                        <div class="input-group input-group-sm" style="max-width: 20rem">
                            <span class="input-group-text"><AppIcon name="search" /></span>
                            <input
                                v-model="search"
                                type="search"
                                class="form-control"
                                :placeholder="$t('access.people.search')"
                                :aria-label="$t('access.people.search')"
                            >
                        </div>
                    </template>
                    <template #cell-roles="{ row }">
                        <span v-if="!row.roles.length" class="text-body-secondary">{{ $t('access.people.noRoles') }}</span>
                        <span v-for="role in row.roles" v-else :key="role.id" class="badge text-bg-light border me-1">{{ role.name }}</span>
                    </template>
                    <template #cell-actions="{ row }">
                        <button v-can="'access.role.manage'" type="button" class="btn btn-outline-primary btn-sm" @click="editMember(row)">
                            {{ $t('access.people.change') }}
                        </button>
                    </template>
                    <template #empty>
                        <EmptyState icon="users" :title="search ? $t('access.people.noMatch') : $t('access.people.none')" />
                    </template>
                </DataTable>
            </template>
        </AppTabs>

        <AppDrawer :open="editingMember !== null" :title="editingMember ? $t('access.people.rolesOf', { name: editingMember.name }) : ''" @close="editingMember = null">
            <form v-if="editingMember" id="member-roles" novalidate @submit.prevent="saveMember">
                <fieldset>
                    <legend class="small text-body-secondary">{{ $t('access.people.chooseRoles') }}</legend>
                    <div v-for="role in assignableRoles" :key="role.id" class="form-check mb-2">
                        <input :id="`m-role-${role.id}`" v-model="memberRoles" class="form-check-input" type="checkbox" :value="role.id">
                        <label :for="`m-role-${role.id}`" class="form-check-label">
                            {{ role.name }}
                            <small v-if="role.description" class="d-block text-body-secondary">{{ role.description }}</small>
                        </label>
                    </div>
                </fieldset>
            </form>
            <template #footer>
                <button type="submit" form="member-roles" class="btn btn-primary btn-sm" :disabled="busy">{{ $t('access.save') }}</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="editingMember = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { fetchMembers, fetchPermissions, fetchRoles, setMemberRoles } from '@/api/access';
import { errorMessage } from '@/api/client';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppTabs from '@/components/layout/AppTabs.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import { useSessionStore } from '@/stores/session';
import { notifyError, notifySuccess } from '@/utils/notify';
import RoleEditor from './RoleEditor.vue';

/** Roles and who holds them, for this school or organization. */
export default {
    name: 'AccessPage',

    components: { AppDrawer, AppIcon, AppTabs, DataTable, EmptyState, ErrorState, LoadingState, PageHeader, RoleEditor },

    data() {
        return {
            tab: 'roles',
            roles: [],
            permissions: [],
            scope: null,
            loading: true,
            error: null,
            editing: null,

            members: [],
            membersTotal: 0,
            membersLoaded: false,
            membersLoading: false,
            membersError: null,
            query: { page: 1, perPage: 50, sort: { key: 'name', direction: 'asc' } },
            search: '',
            searchTimer: null,

            editingMember: null,
            memberRoles: [],
            busy: false,
        };
    },

    computed: {
        tabs() {
            return [
                { key: 'roles', label: this.$t('access.tabs.roles') },
                { key: 'people', label: this.$t('access.tabs.people') },
            ];
        },
        labels() {
            return Object.fromEntries(this.permissions.flatMap((g) => g.permissions.map((p) => [p.name, p.label])));
        },
        /** Only this scope's roles can be given here. */
        assignableRoles() {
            return this.roles.filter((role) => role.level === this.scope);
        },
        memberColumns() {
            const columns = [
                { key: 'name', label: this.$t('access.people.name'), sortable: true, required: true },
                { key: 'roles', label: this.$t('access.tabs.roles') },
            ];
            if (useSessionStore().can('access.role.manage')) {
                columns.push({ key: 'actions', label: this.$t('access.people.actions'), align: 'end', required: true });
            }
            return columns;
        },
    },

    watch: {
        tab(value) {
            if (value === 'people' && !this.membersLoaded) this.loadMembers();
        },
        search() {
            // Wait for a pause in typing before asking the server.
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => {
                this.query.page = 1;
                this.loadMembers();
            }, 300);
        },
    },

    created() {
        this.load();
    },

    beforeUnmount() {
        clearTimeout(this.searchTimer);
    },

    methods: {
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.scope = (await useSessionStore().loadWorkspace()).scope;
                [this.roles, this.permissions] = await Promise.all([fetchRoles(), fetchPermissions()]);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },

        permissionLabels(names) {
            return names.map((name) => this.labels[name] || name).join(', ');
        },

        async roleSaved() {
            this.editing = null;
            notifySuccess(this.$t('access.roles.saved'));
            this.roles = await fetchRoles();
            // A change to one's own role changes what one may do.
            await useSessionStore().refresh();
        },

        async roleDeleted() {
            this.editing = null;
            notifySuccess(this.$t('access.roles.deleted'));
            this.roles = await fetchRoles();
        },

        setPage(page) {
            this.query.page = page;
            this.loadMembers();
        },

        setSort(sort) {
            this.query.sort = sort;
            this.query.page = 1;
            this.loadMembers();
        },

        async loadMembers() {
            this.membersLoading = true;
            this.membersError = null;
            try {
                const { sort, page, perPage } = this.query;
                const result = await fetchMembers({
                    page,
                    perPage,
                    search: this.search.trim() || null,
                    sort: sort.direction === 'desc' ? `-${sort.key}` : sort.key,
                });
                this.members = result.data;
                this.membersTotal = result.meta.total;
                this.membersLoaded = true;
            } catch (error) {
                this.membersError = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.membersLoading = false;
            }
        },

        editMember(member) {
            this.editingMember = member;
            this.memberRoles = member.roles.map((r) => r.id);
        },

        async saveMember() {
            this.busy = true;
            try {
                const saved = await setMemberRoles(this.editingMember.id, this.memberRoles);
                this.members = this.members.map((m) => (m.id === saved.id ? saved : m));
                this.editingMember = null;
                notifySuccess(this.$t('access.people.saved', { name: saved.name }));
                [this.roles] = await Promise.all([fetchRoles(), useSessionStore().refresh()]);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
