<template>
    <form class="card card-body mb-3" novalidate @submit.prevent="save">
        <div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

        <div class="mb-3">
            <label for="role-name" class="form-label">{{ $t('access.roles.name') }}</label>
            <input id="role-name" v-model.trim="form.name" class="form-control" maxlength="100" required>
        </div>
        <div class="mb-3">
            <label for="role-description" class="form-label">{{ $t('access.roles.description') }}</label>
            <input id="role-description" v-model.trim="form.description" class="form-control" maxlength="255">
        </div>
        <div class="form-check mb-3">
            <input id="role-2fa" v-model="form.requires_two_factor" class="form-check-input" type="checkbox">
            <label for="role-2fa" class="form-check-label">{{ $t('access.roles.requiresTwoFactor') }}</label>
        </div>

        <fieldset v-for="group in permissions" :key="group.module" class="mb-3">
            <legend class="h6">{{ group.label }}</legend>
            <div v-for="permission in group.permissions" :key="permission.name" class="form-check">
                <input
                    :id="`perm-${permission.name}`"
                    v-model="form.permissions"
                    class="form-check-input"
                    type="checkbox"
                    :value="permission.name"
                    :disabled="!permission.can_grant"
                >
                <label :for="`perm-${permission.name}`" class="form-check-label">
                    {{ permission.label }}
                    <span v-if="permission.sensitive" class="badge text-bg-warning ms-1">{{ $t('access.roles.sensitive') }}</span>
                </label>
            </div>
        </fieldset>
        <p v-if="hasLockedPermissions" class="small text-body-secondary">{{ $t('access.roles.lockedHelp') }}</p>
        <p v-if="!role" class="small text-body-secondary">{{ $t('access.roles.moreLater') }}</p>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">{{ $t('access.save') }}</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" @click="$emit('cancel')">{{ $t('account.cancel') }}</button>
            <button v-if="role?.can_delete" type="button" class="btn btn-outline-danger btn-sm ms-auto" :disabled="busy" @click="remove">
                {{ $t('access.roles.delete') }}
            </button>
        </div>
    </form>
</template>

<script>
import { createRole, deleteRole, updateRole } from '@/api/access';
import { errorMessage } from '@/api/client';
import { confirmAction } from '@/utils/confirm';

/** Create or change a role: its name, description, two-step rule and permissions. */
export default {
    name: 'RoleEditor',

    props: {
        /** @type {import('@/api/access').Role|null} null for a new role */
        role: { type: Object, default: null },
        /** @type {import('@/api/access').PermissionGroup[]} */
        permissions: { type: Array, required: true },
    },

    emits: ['saved', 'deleted', 'cancel'],

    data() {
        return {
            form: {
                name: this.role?.name ?? '',
                description: this.role?.description ?? '',
                requires_two_factor: this.role?.requires_two_factor ?? false,
                permissions: [...(this.role?.permissions ?? [])],
            },
            busy: false,
            error: null,
        };
    },

    computed: {
        hasLockedPermissions() {
            return this.permissions.some((group) => group.permissions.some((p) => !p.can_grant));
        },
    },

    methods: {
        async save() {
            this.busy = true;
            this.error = null;
            try {
                const saved = this.role ? await updateRole(this.role.id, this.form) : await createRole(this.form);
                this.$emit('saved', saved);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.busy = false;
            }
        },

        async remove() {
            const ok = await confirmAction({
                title: this.$t('access.roles.delete'),
                message: this.$t('access.roles.confirmDelete', { name: this.role.name }),
                confirmLabel: this.$t('access.roles.delete'),
                danger: true,
            });
            if (!ok) return;

            this.busy = true;
            this.error = null;
            try {
                await deleteRole(this.role.id);
                this.$emit('deleted', this.role);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
