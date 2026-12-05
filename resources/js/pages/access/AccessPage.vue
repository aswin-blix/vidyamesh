<template>
    <main class="container py-5" style="max-width: 860px">
        <header class="d-flex justify-content-between align-items-start gap-3 mb-4">
            <div>
                <h1 class="h4 mb-1">{{ $t('access.title') }}</h1>
                <p class="text-body-secondary mb-0">{{ $t('access.intro') }}</p>
            </div>
            <RouterLink :to="{ name: 'home' }" class="btn btn-outline-secondary btn-sm">{{ $t('access.back') }}</RouterLink>
        </header>

        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link" :class="{ active: tab === 'roles' }" role="tab" :aria-selected="tab === 'roles'" @click="tab = 'roles'">
                    {{ $t('access.tabs.roles') }}
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link" :class="{ active: tab === 'people' }" role="tab" :aria-selected="tab === 'people'" @click="openPeople">
                    {{ $t('access.tabs.people') }}
                </button>
            </li>
        </ul>

        <div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>
        <div v-if="loading" class="text-body-secondary" role="status">{{ $t('common.loading') }}</div>

        <!-- Roles -->
        <section v-else-if="tab === 'roles'">
            <div class="d-flex justify-content-end mb-3">
                <button v-can="'access.role.manage'" type="button" class="btn btn-primary btn-sm" :disabled="editing !== null" @click="editing = 'new'">
                    {{ $t('access.roles.new') }}
                </button>
            </div>

            <RoleEditor v-if="editing === 'new'" :permissions="permissions" @saved="roleSaved" @cancel="editing = null" />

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
        </section>

        <!-- People and their roles -->
        <section v-else>
            <p class="text-body-secondary small">{{ $t('access.people.help') }}</p>
            <p v-if="!members.length" class="text-body-secondary">{{ $t('access.people.none') }}</p>
            <ul class="list-group">
                <li v-for="member in members" :key="member.id" class="list-group-item">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <div class="fw-semibold">{{ member.name }}</div>
                            <small class="text-body-secondary">
                                {{ member.roles.length ? member.roles.map((r) => r.name).join(', ') : $t('access.people.noRoles') }}
                            </small>
                        </div>
                        <button
                            v-if="editingMember !== member.id"
                            v-can="'access.role.manage'"
                            type="button"
                            class="btn btn-outline-primary btn-sm"
                            :disabled="editingMember !== null"
                            @click="editMember(member)"
                        >
                            {{ $t('access.people.change') }}
                        </button>
                    </div>
                    <form v-if="editingMember === member.id" class="mt-3" novalidate @submit.prevent="saveMember(member)">
                        <div class="row row-cols-1 row-cols-md-2">
                            <div v-for="role in assignableRoles" :key="role.id" class="col form-check">
                                <input :id="`m-${member.id}-${role.id}`" v-model="memberRoles" class="form-check-input" type="checkbox" :value="role.id">
                                <label :for="`m-${member.id}-${role.id}`" class="form-check-label">{{ role.name }}</label>
                            </div>
                        </div>
                        <div class="d-flex gap-2 mt-2">
                            <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">{{ $t('access.save') }}</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" @click="editingMember = null">{{ $t('account.cancel') }}</button>
                        </div>
                    </form>
                </li>
            </ul>
            <button v-if="membersPage < membersLastPage" type="button" class="btn btn-link mt-2" :disabled="busy" @click="loadMembers(membersPage + 1)">
                {{ $t('access.people.more') }}
            </button>
        </section>
    </main>
</template>

<script>
import { fetchMembers, fetchPermissions, fetchRoles, setMemberRoles } from '@/api/access';
import { errorMessage } from '@/api/client';
import { useSessionStore } from '@/stores/session';
import RoleEditor from './RoleEditor.vue';

/**
 * Roles and who holds them, for this school or organization.
 * A plain screen until the M5 component library; every action is real.
 */
export default {
    name: 'AccessPage',

    components: { RoleEditor },

    data() {
        return {
            tab: 'roles',
            roles: [],
            permissions: [],
            members: [],
            membersPage: 0,
            membersLastPage: 1,
            editing: null,
            editingMember: null,
            memberRoles: [],
            scope: null,
            loading: true,
            busy: false,
            error: null,
        };
    },

    computed: {
        labels() {
            return Object.fromEntries(this.permissions.flatMap((g) => g.permissions.map((p) => [p.name, p.label])));
        },
        /** Only this scope's roles can be given here. */
        assignableRoles() {
            return this.roles.filter((role) => role.level === this.scope);
        },
    },

    async created() {
        try {
            const session = useSessionStore();
            this.scope = (await session.loadWorkspace()).scope;
            [this.roles, this.permissions] = await Promise.all([fetchRoles(), fetchPermissions()]);
        } catch (error) {
            this.error = errorMessage(error) || this.$t('auth.errors.generic');
        } finally {
            this.loading = false;
        }
    },

    methods: {
        permissionLabels(names) {
            return names.map((name) => this.labels[name] || name).join(', ');
        },

        async reloadRoles() {
            this.roles = await fetchRoles();
        },

        async roleSaved() {
            this.editing = null;
            await this.reloadRoles();
            // A change to one's own role changes what one may do.
            await useSessionStore().refresh();
        },

        async roleDeleted() {
            this.editing = null;
            await this.reloadRoles();
        },

        async openPeople() {
            this.tab = 'people';
            if (this.membersPage === 0) await this.loadMembers(1);
        },

        async loadMembers(page) {
            this.busy = true;
            this.error = null;
            try {
                const result = await fetchMembers(page);
                this.members = page === 1 ? result.data : [...this.members, ...result.data];
                this.membersPage = result.meta.current_page;
                this.membersLastPage = result.meta.last_page;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('auth.errors.generic');
            } finally {
                this.busy = false;
            }
        },

        editMember(member) {
            this.editingMember = member.id;
            this.memberRoles = member.roles.map((r) => r.id);
        },

        async saveMember(member) {
            this.busy = true;
            this.error = null;
            try {
                const saved = await setMemberRoles(member.id, this.memberRoles);
                this.members = this.members.map((m) => (m.id === saved.id ? saved : m));
                this.editingMember = null;
                await Promise.all([this.reloadRoles(), useSessionStore().refresh()]);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('auth.errors.generic');
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
