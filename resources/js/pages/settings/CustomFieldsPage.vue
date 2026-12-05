<template>
    <div>
        <PageHeader :title="$t('customFields.title')" :subtitle="$t('customFields.intro')" />

        <LoadingState v-if="entitiesLoading" :rows="3" />
        <ErrorState v-else-if="entitiesError" :message="entitiesError" @retry="loadEntities" />
        <EmptyState v-else-if="!entities.length" icon="columns" :title="$t('customFields.noEntities')" />

        <AppTabs v-else v-model="entity" :tabs="tabs">
            <template #[entity]>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="form-check mb-0">
                        <input id="cf-show-removed" v-model="showRemoved" class="form-check-input" type="checkbox">
                        <label class="form-check-label small" for="cf-show-removed">{{ $t('customFields.showRemoved') }}</label>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <small class="text-body-secondary">{{ $t('customFields.count', { count: activeCount, limit: currentEntity?.limit ?? 50 }) }}</small>
                        <button v-can="'custom_fields.field.manage'" type="button" class="btn btn-primary btn-sm" :disabled="loading || activeCount >= (currentEntity?.limit ?? 50)" @click="startNew">
                            {{ $t('customFields.add') }}
                        </button>
                    </div>
                </div>

                <DataTable
                    :columns="columns"
                    :rows="shownFields"
                    :total="shownFields.length"
                    :per-page="100"
                    :loading="loading"
                    :error="error"
                    :caption="$t('customFields.tableCaption', { entity: currentEntity?.label ?? '' })"
                    label-key="label"
                    :storage-key="`custom-fields.${entity}`"
                    @retry="loadFields"
                >
                    <template #cell-order="{ row }">
                        <div v-if="!row.archived" class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary" :disabled="saving || isFirst(row)" :aria-label="$t('customFields.moveUp', { field: row.label })" @click="move(row, -1)">
                                <AppIcon name="sortUp" />
                            </button>
                            <button type="button" class="btn btn-outline-secondary" :disabled="saving || isLast(row)" :aria-label="$t('customFields.moveDown', { field: row.label })" @click="move(row, 1)">
                                <AppIcon name="sortDown" />
                            </button>
                        </div>
                    </template>
                    <template #cell-label="{ row }">
                        {{ row.label }}
                        <small v-if="row.label_local" class="d-block text-body-secondary">{{ row.label_local }}</small>
                    </template>
                    <template #cell-key="{ value }"><code>{{ value }}</code></template>
                    <template #cell-type="{ row }">
                        {{ $t(`customFields.types.${row.type}`) }}
                        <small v-if="row.options" class="d-block text-body-secondary text-truncate" style="max-width: 16rem">{{ row.options.map((o) => o.label).join(', ') }}</small>
                    </template>
                    <template #cell-flags="{ row }">
                        <span v-if="row.archived" class="badge text-bg-secondary me-1">{{ $t('customFields.flags.removed') }}</span>
                        <span v-if="row.is_required" class="badge text-bg-light border me-1">{{ $t('customFields.flags.required') }}</span>
                        <span v-if="row.show_in_list" class="badge text-bg-light border me-1">{{ $t('customFields.flags.inLists') }}</span>
                        <span v-if="row.is_sensitive" class="badge text-bg-warning me-1">{{ $t('customFields.flags.sensitive') }}</span>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="d-flex justify-content-end gap-1">
                            <button v-if="!row.archived" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('customFields.edit')}: ${row.label}`" @click="startEdit(row)">
                                {{ $t('customFields.edit') }}
                            </button>
                            <button v-if="!row.archived" type="button" class="btn btn-outline-danger btn-sm" :disabled="saving" :aria-label="`${$t('customFields.remove')}: ${row.label}`" @click="archive(row)">
                                {{ $t('customFields.remove') }}
                            </button>
                            <button v-else type="button" class="btn btn-outline-secondary btn-sm" :disabled="saving" :aria-label="`${$t('customFields.restore')}: ${row.label}`" @click="restore(row)">
                                {{ $t('customFields.restore') }}
                            </button>
                        </div>
                    </template>
                    <template #empty>
                        <EmptyState icon="columns" :title="$t('customFields.empty')" />
                    </template>
                </DataTable>
            </template>
        </AppTabs>

        <AppDrawer :open="form !== null" :title="editing ? $t('customFields.editTitle', { field: editing.label }) : $t('customFields.addTitle')" @close="form = null">
            <form v-if="form" id="cf-form" novalidate @submit.prevent="save">
                <FormErrors :errors="formErrors" />
                <TextField v-model="form.label" :label="$t('customFields.form.label')" :maxlength="100" :error="formErrors.label" required @update:model-value="suggestKey" />
                <TextField v-model="form.label_local" :label="$t('customFields.form.labelLocal')" :hint="$t('customFields.form.labelLocalHint')" :maxlength="100" :error="formErrors.label_local" />
                <TextField
                    v-model="form.key"
                    :label="$t('customFields.form.key')"
                    :hint="locked ? $t('customFields.form.lockedHint') : $t('customFields.form.keyHint')"
                    :maxlength="40"
                    :error="formErrors.key"
                    :disabled="locked"
                    required
                    @update:model-value="keyTouched = true"
                />
                <SelectField v-model="form.type" :label="$t('customFields.form.type')" :options="typeOptions" :error="formErrors.type" :disabled="locked" required />

                <fieldset v-if="hasOptions" class="mb-3">
                    <legend class="form-label fs-6">{{ $t('customFields.form.options') }}</legend>
                    <div v-for="(option, index) in form.options" :key="index" class="row g-2 align-items-start mb-2">
                        <div class="col">
                            <input v-model="option.label" class="form-control form-control-sm" :aria-label="$t('customFields.form.optionLabel', { n: index + 1 })" maxlength="100" required>
                        </div>
                        <div class="col">
                            <input v-model="option.label_local" class="form-control form-control-sm" :aria-label="$t('customFields.form.optionLabelLocal', { n: index + 1 })" :placeholder="$t('customFields.form.optionLocalPlaceholder')" maxlength="100">
                        </div>
                        <div class="col-auto">
                            <button type="button" class="btn btn-sm btn-outline-danger" :aria-label="$t('customFields.form.removeOption', { n: index + 1 })" :disabled="form.options.length === 1" @click="form.options.splice(index, 1)">
                                <AppIcon name="close" />
                            </button>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" :disabled="form.options.length >= 50" @click="form.options.push({ value: null, label: '', label_local: '' })">
                        {{ $t('customFields.form.addOption') }}
                    </button>
                    <div v-if="formErrors.options" class="text-danger small mt-1">{{ formErrors.options }}</div>
                </fieldset>

                <div class="form-check mb-2">
                    <input id="cf-required" v-model="form.is_required" class="form-check-input" type="checkbox" aria-describedby="cf-required-hint">
                    <label class="form-check-label" for="cf-required">{{ $t('customFields.form.required') }}</label>
                    <div id="cf-required-hint" class="form-text">{{ $t('customFields.form.requiredHint') }}</div>
                </div>
                <div class="form-check mb-2">
                    <input id="cf-in-lists" v-model="form.show_in_list" class="form-check-input" type="checkbox">
                    <label class="form-check-label" for="cf-in-lists">{{ $t('customFields.form.inLists') }}</label>
                </div>
                <div class="form-check mb-2">
                    <input id="cf-sensitive" v-model="form.is_sensitive" class="form-check-input" type="checkbox" aria-describedby="cf-sensitive-hint">
                    <label class="form-check-label" for="cf-sensitive">{{ $t('customFields.form.sensitive') }}</label>
                    <div id="cf-sensitive-hint" class="form-text">{{ $t('customFields.form.sensitiveHint') }}</div>
                </div>
            </form>
            <template #footer>
                <button type="submit" form="cf-form" class="btn btn-primary" :disabled="saving">{{ $t('customFields.form.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import {
    archiveCustomField, createCustomField, fetchCustomFieldEntities, fetchCustomFields, reorderCustomFields, restoreCustomField, updateCustomField,
} from '@/api/customFields';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppTabs from '@/components/layout/AppTabs.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { notifyError, notifySuccess } from '@/utils/notify';

const TYPES = ['text', 'long_text', 'number', 'date', 'choice', 'multi_choice', 'yes_no', 'file'];

/** A key from a label: small letters, digits and underscores. Tamil or Hindi labels give nothing; the admin types one. */
function keyFrom(label) {
    return label.normalize('NFKD').replace(/[̀-ͯ]/g, '').toLowerCase()
        .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').replace(/^[^a-z]+/, '').slice(0, 40);
}

/** Settings → Custom fields: the extra fields this school adds to students, staff and other records (decision 64). */
export default {
    name: 'CustomFieldsPage',
    components: { AppDrawer, AppIcon, AppTabs, DataTable, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return {
            entities: [],
            entitiesLoading: true,
            entitiesError: null,
            entity: '',
            fields: [],
            loading: false,
            error: null,
            showRemoved: false,
            form: null,
            editing: null,
            keyTouched: false,
            formErrors: {},
            saving: false,
        };
    },
    computed: {
        canManage() {
            return useSessionStore().can('custom_fields.field.manage');
        },
        tabs() {
            return this.entities.map((e) => ({ key: e.key, label: e.label }));
        },
        currentEntity() {
            return this.entities.find((e) => e.key === this.entity) || null;
        },
        activeFields() {
            return this.fields.filter((f) => !f.archived);
        },
        activeCount() {
            return this.activeFields.length;
        },
        shownFields() {
            return this.showRemoved ? this.fields : this.activeFields;
        },
        columns() {
            return [
                ...(this.canManage ? [{ key: 'order', label: this.$t('customFields.columns.order'), required: true }] : []),
                { key: 'label', label: this.$t('customFields.columns.label'), required: true },
                { key: 'key', label: this.$t('customFields.columns.key') },
                { key: 'type', label: this.$t('customFields.columns.type') },
                { key: 'flags', label: this.$t('customFields.columns.flags') },
                ...(this.canManage ? [{ key: 'actions', label: this.$t('customFields.columns.actions'), align: 'end', required: true }] : []),
            ];
        },
        typeOptions() {
            return TYPES.map((t) => ({ value: t, label: this.$t(`customFields.types.${t}`) }));
        },
        hasOptions() {
            return this.form && ['choice', 'multi_choice'].includes(this.form.type);
        },
        locked() {
            return Boolean(this.editing?.in_use);
        },
    },
    watch: {
        entity() {
            this.loadFields();
        },
    },
    created() {
        this.loadEntities();
    },
    methods: {
        async loadEntities() {
            this.entitiesLoading = true;
            this.entitiesError = null;
            try {
                this.entities = await fetchCustomFieldEntities();
                if (this.entities.length && !this.entity) {
                    this.entity = this.entities[0].key;
                }
            } catch (error) {
                this.entitiesError = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.entitiesLoading = false;
            }
        },

        async loadFields() {
            this.loading = true;
            this.error = null;
            try {
                this.fields = await fetchCustomFields(this.entity, { archived: true });
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },

        startNew() {
            this.editing = null;
            this.keyTouched = false;
            this.formErrors = {};
            this.form = { label: '', label_local: '', key: '', type: 'text', options: [{ value: null, label: '', label_local: '' }], is_required: false, show_in_list: false, is_sensitive: false };
        },

        startEdit(row) {
            this.editing = row;
            this.keyTouched = true;
            this.formErrors = {};
            this.form = {
                label: row.label,
                label_local: row.label_local || '',
                key: row.key,
                type: row.type,
                options: row.options ? row.options.map((o) => ({ ...o, label_local: o.label_local || '' })) : [{ value: null, label: '', label_local: '' }],
                is_required: row.is_required,
                show_in_list: row.show_in_list,
                is_sensitive: row.is_sensitive,
            };
        },

        suggestKey(label) {
            if (!this.editing && !this.keyTouched) {
                this.form.key = keyFrom(label);
            }
        },

        async save() {
            this.saving = true;
            this.formErrors = {};
            const payload = {
                ...this.form,
                label_local: this.form.label_local || null,
                options: this.hasOptions ? this.form.options.map((o) => ({ value: o.value || null, label: o.label, label_local: o.label_local || null })) : null,
            };
            try {
                if (this.editing) {
                    await updateCustomField(this.entity, this.editing.id, payload);
                } else {
                    await createCustomField(this.entity, payload);
                }
                notifySuccess(this.$t('customFields.saved', { field: payload.label }));
                this.form = null;
                await Promise.all([this.loadFields(), this.loadEntities()]);
            } catch (error) {
                const errors = error?.response?.status === 422 ? error.response.data.errors : null;
                if (errors) {
                    this.formErrors = Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field.startsWith('options.') ? 'options' : field, messages[0]]));
                } else {
                    notifyError(errorMessage(error) || this.$t('errors.generic'));
                }
            } finally {
                this.saving = false;
            }
        },

        async archive(row) {
            const confirmed = await confirmAction({
                title: this.$t('customFields.removeConfirm.title', { field: row.label }),
                message: this.$t('customFields.removeConfirm.message'),
                confirmLabel: this.$t('customFields.remove'),
                danger: true,
            });
            if (!confirmed) return;
            await this.change(() => archiveCustomField(this.entity, row.id), this.$t('customFields.removed', { field: row.label }));
        },

        async restore(row) {
            await this.change(() => restoreCustomField(this.entity, row.id), this.$t('customFields.restored', { field: row.label }));
        },

        async change(action, message) {
            this.saving = true;
            try {
                await action();
                notifySuccess(message);
                await Promise.all([this.loadFields(), this.loadEntities()]);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.saving = false;
            }
        },

        isFirst(row) {
            return this.activeFields[0]?.id === row.id;
        },
        isLast(row) {
            return this.activeFields[this.activeFields.length - 1]?.id === row.id;
        },

        async move(row, step) {
            const ids = this.activeFields.map((f) => f.id);
            const from = ids.indexOf(row.id);
            const to = from + step;
            if (to < 0 || to >= ids.length) return;
            [ids[from], ids[to]] = [ids[to], ids[from]];
            await this.change(() => reorderCustomFields(this.entity, ids), this.$t('customFields.moved', { field: row.label }));
        },
    },
};
</script>
