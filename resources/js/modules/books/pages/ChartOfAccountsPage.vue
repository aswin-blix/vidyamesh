<template>
    <div>
        <PageHeader :title="entityName ? $t('accounting.chart.titleOf', { name: entityName }) : $t('accounting.chart.title')" :subtitle="$t('accounting.chart.intro')">
            <template #actions>
                <RouterLink :to="{ name: 'books' }" class="btn btn-outline-secondary">{{ $t('accounting.chart.back') }}</RouterLink>
                <button v-if="canManage && !loading && !error" type="button" class="btn btn-primary" @click="start(null)">{{ $t('accounting.chart.add') }}</button>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="10" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <div v-else class="card">
            <div class="table-responsive">
                <table class="table vm-table table-sm align-middle mb-0">
                    <caption class="visually-hidden">{{ $t('accounting.chart.titleOf', { name: entityName }) }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('accounting.chart.code') }}</th>
                            <th scope="col">{{ $t('accounting.chart.name') }}</th>
                            <th scope="col">{{ $t('accounting.chart.kind') }}</th>
                            <th scope="col">{{ $t('accounting.chart.usedFor') }}</th>
                            <th scope="col">{{ $t('accounting.chart.status') }}</th>
                            <th v-if="canManage" scope="col" class="text-end">{{ $t('accounting.chart.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="account in accounts" :key="account.id" :class="{ 'text-body-secondary': !account.is_active }">
                            <td class="font-monospace">{{ account.code }}</td>
                            <td :style="{ paddingInlineStart: `${0.5 + account.depth * 1.25}rem` }" :class="{ 'fw-semibold': account.is_group }">
                                {{ account.name }}
                                <span v-if="account.is_contra" class="badge text-bg-light ms-1">{{ $t('accounting.chart.contra') }}</span>
                            </td>
                            <td>{{ $t(`accounting.chart.kinds.${account.kind}`) }}</td>
                            <td class="small">{{ account.keys.map((k) => $t(`accounting.chart.keys.${k}`)).join(', ') || '—' }}</td>
                            <td>{{ account.is_group ? $t('accounting.chart.group') : (account.is_active ? $t('accounting.chart.active') : $t('accounting.chart.inactive')) }}</td>
                            <td v-if="canManage" class="text-end">
                                <button v-if="account.parent && !account.bank" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('accounting.chart.edit')}: ${account.code} ${account.name}`" @click="start(account)">{{ $t('accounting.chart.edit') }}</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <AppDrawer :open="form !== null" :title="form?.id ? $t('accounting.chart.editTitle') : $t('accounting.chart.add')" @close="form = null">
            <form v-if="form" id="account-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <SelectField v-model="form.parent" :label="$t('accounting.chart.parent')" :options="groupOptions" :placeholder="$t('accounting.chart.choose')" :hint="form.id ? $t('accounting.chart.parentHint') : null" :error="errors.parent" required />
                <TextField v-model="form.code" :label="$t('accounting.chart.code')" :hint="$t('accounting.chart.codeHint')" :error="errors.code" :maxlength="10" required />
                <TextField v-model="form.name" :label="$t('accounting.chart.name')" :error="errors.name" :maxlength="120" required />
                <div v-if="!form.id" class="form-check mb-3">
                    <input id="account-group" v-model="form.is_group" class="form-check-input" type="checkbox">
                    <label class="form-check-label" for="account-group">{{ $t('accounting.chart.isGroup') }}</label>
                    <div class="form-text">{{ $t('accounting.chart.isGroupHint') }}</div>
                </div>
                <div v-if="form.id && !form.isGroup" class="form-check mb-3">
                    <input id="account-active" v-model="form.is_active" class="form-check-input" type="checkbox">
                    <label class="form-check-label" for="account-active">{{ $t('accounting.chart.isActive') }}</label>
                    <div class="form-text">{{ $t('accounting.chart.isActiveHint') }}</div>
                    <div v-if="errors.is_active" class="invalid-feedback d-block">{{ errors.is_active }}</div>
                </div>
            </form>
            <template #footer>
                <button type="submit" form="account-form" class="btn btn-primary" :disabled="busy">{{ $t('accounting.chart.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { createAccount, fetchChart, updateAccount } from '@/api/accounting';
import { errorMessage } from '@/api/client';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * An entity's chart of accounts (decision 110): groups and accounts in code order, what the
 * posting rules use each for, and the Accountant's own accounts. An account a rule uses stays
 * active, and an account stays under a group of its kind.
 */
export default {
    name: 'ChartOfAccountsPage',
    components: { AppDrawer, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    props: {
        entity: { type: String, required: true },
    },
    data() {
        return { accounts: [], entityName: '', loading: true, error: null, form: null, errors: {}, busy: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('accounting.books.manage');
        },
        /** The groups an account may go under: any group, or, when changing one, the groups of its kind. */
        groupOptions() {
            const kind = this.form?.kind;
            return this.accounts
                .filter((a) => a.is_group && a.id !== this.form?.id && (!kind || a.kind === kind))
                .map((a) => ({ value: a.id, label: `${a.code} ${a.name}` }));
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
                this.show(await fetchChart(this.entity));
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        show(answer) {
            this.accounts = answer.data;
            this.entityName = answer.meta.entity.name;
        },
        start(account) {
            this.errors = {};
            this.form = account
                ? { id: account.id, code: account.code, name: account.name, parent: account.parent, is_active: account.is_active, kind: account.kind, isGroup: account.is_group }
                : { id: null, code: '', name: '', parent: '', is_group: false, kind: null };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const form = this.form;
            try {
                const answer = form.id
                    ? await updateAccount(form.id, { code: form.code, name: form.name, parent: form.parent, is_active: form.is_active })
                    : await createAccount(this.entity, { code: form.code, name: form.name, parent: form.parent || null, is_group: form.is_group });
                this.show(answer);
                this.form = null;
                notifySuccess(this.$t('accounting.chart.saved', { code: form.code }));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
