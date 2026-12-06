<template>
    <div>
        <PageHeader :title="$t('legalEntities.title')" :subtitle="$t('legalEntities.intro')">
            <template #actions>
                <RouterLink v-if="$route.query.from === 'setup'" :to="{ name: 'setup' }" class="btn btn-outline-secondary">{{ $t('setup.back') }}</RouterLink>
                <button v-if="canManage && !loading && !error" type="button" class="btn btn-primary" @click="startEntity(null)">{{ $t('legalEntities.add') }}</button>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <EmptyState v-else-if="!entities.length" icon="file" :title="$t('legalEntities.empty')" :text="$t('legalEntities.emptyHelp')" />

        <section v-for="entity in entities" v-else :key="entity.id" class="card mb-3" :aria-labelledby="`entity-${entity.id}`">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-start gap-2 mb-3">
                    <div class="me-auto">
                        <h2 :id="`entity-${entity.id}`" class="h5 mb-1">{{ entity.name }}</h2>
                        <span class="badge text-bg-light me-1">{{ $t(`legalEntities.kinds.${entity.kind}`) }}</span>
                        <span v-if="!entity.is_active" class="badge text-bg-secondary">{{ $t('legalEntities.inactive') }}</span>
                    </div>
                    <button v-if="canManage" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('legalEntities.edit')}: ${entity.name}`" @click="startEntity(entity)">{{ $t('legalEntities.edit') }}</button>
                </div>

                <dl class="row small mb-0">
                    <dt class="col-sm-4 col-lg-2">{{ $t('legalEntities.fields.pan') }}</dt>
                    <dd class="col-sm-8 col-lg-4 font-monospace">{{ entity.pan || '—' }}</dd>
                    <dt class="col-sm-4 col-lg-2">{{ $t('legalEntities.fields.gstin') }}</dt>
                    <dd class="col-sm-8 col-lg-4 font-monospace">{{ entity.gstin || '—' }}</dd>
                    <dt class="col-sm-4 col-lg-2">{{ $t('legalEntities.fields.tan') }}</dt>
                    <dd class="col-sm-8 col-lg-4 font-monospace">{{ entity.tan || '—' }}</dd>
                    <dt class="col-sm-4 col-lg-2">{{ $t('legalEntities.fields.registrationNo') }}</dt>
                    <dd class="col-sm-8 col-lg-4">{{ entity.registration_no || '—' }}</dd>
                    <dt class="col-sm-4 col-lg-2">{{ $t('legalEntities.fields.accountingBasis') }}</dt>
                    <dd class="col-sm-8 col-lg-4">
                        <template v-if="entity.accounting_basis">{{ $t(`legalEntities.bases.${entity.accounting_basis}`) }}</template>
                        <span v-else class="text-warning-emphasis">{{ $t('legalEntities.basisNotChosen') }}</span>
                    </dd>
                    <dt class="col-sm-4 col-lg-2">{{ $t('legalEntities.fields.booksStartOn') }}</dt>
                    <dd class="col-sm-8 col-lg-4">{{ entity.books_start_on ? formatDate(entity.books_start_on) : '—' }}</dd>
                    <template v-if="entity.address">
                        <dt class="col-sm-4 col-lg-2">{{ $t('legalEntities.fields.address') }}</dt>
                        <dd class="col-sm-8 col-lg-10">{{ entity.address }}</dd>
                    </template>
                </dl>
            </div>

            <div class="card-body border-top pt-3">
                <div class="d-flex align-items-center mb-2">
                    <h3 class="h6 mb-0 me-auto">{{ $t('legalEntities.accounts.title') }}</h3>
                    <button v-if="canManageAccounts && entity.is_active" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('legalEntities.accounts.add')}: ${entity.name}`" @click="startAccount(entity, null)">{{ $t('legalEntities.accounts.add') }}</button>
                </div>
                <p v-if="!entity.bank_accounts.length" class="small text-body-secondary mb-0">{{ $t('legalEntities.accounts.none') }}</p>
                <div v-else class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('legalEntities.accounts.of', { name: entity.name }) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('legalEntities.accounts.bank') }}</th>
                                <th scope="col">{{ $t('legalEntities.accounts.number') }}</th>
                                <th scope="col">{{ $t('legalEntities.accounts.ifsc') }}</th>
                                <th scope="col">{{ $t('legalEntities.accounts.type') }}</th>
                                <th scope="col">{{ $t('legalEntities.accounts.status') }}</th>
                                <th v-if="canManageAccounts" scope="col" class="text-end">{{ $t('legalEntities.accounts.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="account in entity.bank_accounts" :key="account.id">
                                <td>{{ account.bank_name }}<span v-if="account.branch" class="d-block small text-body-secondary">{{ account.branch }}</span></td>
                                <td class="font-monospace">{{ account.account_no }}</td>
                                <td class="font-monospace">{{ account.ifsc }}</td>
                                <td>{{ $t(`legalEntities.accountTypes.${account.account_type}`) }}</td>
                                <td>{{ account.is_active ? $t('legalEntities.active') : $t('legalEntities.inactive') }}</td>
                                <td v-if="canManageAccounts" class="text-end">
                                    <button type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('legalEntities.edit')}: ${account.bank_name} ${account.account_no}`" @click="startAccount(entity, account)">{{ $t('legalEntities.edit') }}</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <AppDrawer :open="entityForm !== null" :title="entityForm?.id ? $t('legalEntities.editTitle') : $t('legalEntities.add')" @close="entityForm = null">
            <form v-if="entityForm" id="entity-form" novalidate @submit.prevent="saveEntity">
                <FormErrors :errors="errors" />
                <TextField v-model="entityForm.name" :label="$t('legalEntities.fields.name')" :hint="$t('legalEntities.fields.nameHint')" :error="errors.name" :maxlength="150" required />
                <SelectField v-model="entityForm.kind" :label="$t('legalEntities.fields.kind')" :options="kindOptions" :placeholder="$t('legalEntities.choose')" :error="errors.kind" required />
                <TextField v-model="entityForm.pan" :label="$t('legalEntities.fields.pan')" :hint="entityForm.id && entityForm.savedPan ? $t('legalEntities.fields.panKeep', { pan: entityForm.savedPan }) : $t('legalEntities.fields.panHint')" :error="errors.pan" :maxlength="12" autocomplete="off" />
                <TextField v-model="entityForm.gstin" :label="$t('legalEntities.fields.gstin')" :hint="$t('legalEntities.fields.gstinHint')" :error="errors.gstin" :maxlength="17" autocomplete="off" />
                <TextField v-model="entityForm.tan" :label="$t('legalEntities.fields.tan')" :error="errors.tan" :maxlength="12" autocomplete="off" />
                <TextField v-model="entityForm.registration_no" :label="$t('legalEntities.fields.registrationNo')" :hint="$t('legalEntities.fields.registrationNoHint')" :error="errors.registration_no" :maxlength="100" />
                <div class="mb-3">
                    <label for="entity-address" class="form-label">{{ $t('legalEntities.fields.address') }}</label>
                    <textarea id="entity-address" v-model="entityForm.address" class="form-control" :class="{ 'is-invalid': errors.address }" rows="3" maxlength="500" :aria-describedby="errors.address ? 'entity-address-error' : null" />
                    <div v-if="errors.address" id="entity-address-error" class="invalid-feedback">{{ errors.address }}</div>
                </div>
                <SelectField v-model="entityForm.accounting_basis" :label="$t('legalEntities.fields.accountingBasis')" :options="basisOptions" :placeholder="$t('legalEntities.basisNotChosen')" :hint="$t('legalEntities.fields.accountingBasisHint')" :error="errors.accounting_basis" />
                <DateField v-model="entityForm.books_start_on" :label="$t('legalEntities.fields.booksStartOn')" :hint="$t('legalEntities.fields.booksStartOnHint')" :error="errors.books_start_on" />
                <div v-if="entityForm.id" class="form-check mb-3">
                    <input id="entity-active" v-model="entityForm.is_active" class="form-check-input" type="checkbox">
                    <label class="form-check-label" for="entity-active">{{ $t('legalEntities.fields.isActive') }}</label>
                    <div class="form-text">{{ $t('legalEntities.fields.isActiveHint') }}</div>
                </div>
            </form>
            <template #footer>
                <button type="submit" form="entity-form" class="btn btn-primary" :disabled="busy">{{ $t('legalEntities.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="entityForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="accountForm !== null" :title="accountForm ? (accountForm.id ? $t('legalEntities.accounts.editTitle') : $t('legalEntities.accounts.add')) + ' · ' + accountForm.entityName : ''" @close="accountForm = null">
            <form v-if="accountForm" id="account-form" novalidate @submit.prevent="saveAccount">
                <FormErrors :errors="errors" />
                <TextField v-model="accountForm.bank_name" :label="$t('legalEntities.accounts.bank')" :hint="$t('legalEntities.accounts.bankHint')" :error="errors.bank_name" :maxlength="100" required />
                <TextField v-model="accountForm.branch" :label="$t('legalEntities.accounts.branch')" :error="errors.branch" :maxlength="100" />
                <TextField v-model="accountForm.account_no" :label="$t('legalEntities.accounts.number')" :hint="accountForm.id ? $t('legalEntities.accounts.numberKeep', { number: accountForm.savedNumber }) : null" :error="errors.account_no" inputmode="numeric" autocomplete="off" :maxlength="22" :required="!accountForm.id" />
                <TextField v-model="accountForm.account_no_confirmation" :label="$t('legalEntities.accounts.numberAgain')" inputmode="numeric" autocomplete="off" :maxlength="22" :required="!accountForm.id" />
                <TextField v-model="accountForm.ifsc" :label="$t('legalEntities.accounts.ifsc')" :hint="$t('legalEntities.accounts.ifscHint')" :error="errors.ifsc" :maxlength="11" autocomplete="off" required />
                <SelectField v-model="accountForm.account_type" :label="$t('legalEntities.accounts.type')" :options="accountTypeOptions" :error="errors.account_type" required />
                <div v-if="accountForm.id" class="form-check mb-3">
                    <input id="account-active" v-model="accountForm.is_active" class="form-check-input" type="checkbox">
                    <label class="form-check-label" for="account-active">{{ $t('legalEntities.accounts.isActive') }}</label>
                </div>
                <TextField v-model="accountForm.password" type="password" :label="$t('legalEntities.accounts.password')" :hint="$t('legalEntities.accounts.passwordHint')" :error="errors.password" autocomplete="current-password" required />
            </form>
            <template #footer>
                <button type="submit" form="account-form" class="btn btn-primary" :disabled="busy">{{ $t('legalEntities.accounts.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="accountForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { createBankAccount, createLegalEntity, fetchLegalEntities, updateBankAccount, updateLegalEntity } from '@/api/legalEntities';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/** Empty text boxes are sent as nothing. */
function values(form, fields) {
    return Object.fromEntries(fields.map((f) => [f, form[f] === '' ? null : form[f]]));
}

const ENTITY_FIELDS = ['name', 'kind', 'pan', 'tan', 'gstin', 'registration_no', 'address', 'accounting_basis', 'books_start_on'];
const ACCOUNT_FIELDS = ['bank_name', 'branch', 'account_no', 'account_no_confirmation', 'ifsc', 'account_type', 'password'];

/**
 * Settings → Legal entities: the trusts, societies and companies the schools collect money for,
 * and their bank accounts (decision 79). Shared by every school of the organization.
 */
export default {
    name: 'LegalEntitiesPage',
    components: { AppDrawer, DateField, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return { entities: [], meta: null, loading: true, error: null, entityForm: null, accountForm: null, errors: {}, busy: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('school.legal_entity.manage');
        },
        canManageAccounts() {
            return useSessionStore().can('school.bank_account.manage');
        },
        kindOptions() {
            return this.meta.kinds.map((k) => ({ value: k, label: this.$t(`legalEntities.kinds.${k}`) }));
        },
        basisOptions() {
            return this.meta.accounting_bases.map((b) => ({ value: b, label: this.$t(`legalEntities.bases.${b}`) }));
        },
        accountTypeOptions() {
            return this.meta.account_types.map((t) => ({ value: t, label: this.$t(`legalEntities.accountTypes.${t}`) }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchLegalEntities();
                this.entities = result.data;
                this.meta = result.meta;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startEntity(entity) {
            this.errors = {};
            this.entityForm = entity
                ? { ...Object.fromEntries(ENTITY_FIELDS.map((f) => [f, entity[f] ?? ''])), pan: '', savedPan: entity.pan, id: entity.id, is_active: entity.is_active }
                : { ...Object.fromEntries(ENTITY_FIELDS.map((f) => [f, ''])), id: null };
        },
        startAccount(entity, account) {
            this.errors = {};
            this.accountForm = {
                ...Object.fromEntries(ACCOUNT_FIELDS.map((f) => [f, account?.[f] ?? ''])),
                account_no: '', account_no_confirmation: '', password: '',
                account_type: account?.account_type ?? 'current',
                savedNumber: account?.account_no, is_active: account?.is_active ?? true,
                id: account?.id ?? null, entityId: entity.id, entityName: entity.name,
            };
        },
        async saveEntity() {
            this.busy = true;
            this.errors = {};
            try {
                const form = this.entityForm;
                const body = values(form, ENTITY_FIELDS);
                if (form.id) {
                    await updateLegalEntity(form.id, { ...body, is_active: form.is_active });
                } else {
                    await createLegalEntity(body);
                }
                this.entityForm = null;
                notifySuccess(this.$t('legalEntities.saved'));
                await this.load();
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async saveAccount() {
            this.busy = true;
            this.errors = {};
            try {
                const form = this.accountForm;
                const body = values(form, ACCOUNT_FIELDS);
                if (form.id) {
                    await updateBankAccount(form.id, { ...body, is_active: form.is_active });
                } else {
                    await createBankAccount(form.entityId, body);
                }
                this.accountForm = null;
                notifySuccess(this.$t('legalEntities.accounts.saved'));
                await this.load();
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
                // The password is never kept in the form after a try.
                this.accountForm.password = '';
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
