<template>
    <div>
        <PageHeader :title="$t('fees.heads.title')" :subtitle="$t('fees.heads.intro')">
            <template v-if="canManage && !loading && !error" #actions>
                <button v-if="tab === 'heads'" type="button" class="btn btn-outline-primary" :disabled="!readyEntities.length" @click="startUsual">{{ $t('fees.heads.usual') }}</button>
                <button v-if="tab === 'heads'" type="button" class="btn btn-primary" :disabled="!readyEntities.length" @click="startHead(null)">{{ $t('fees.heads.add') }}</button>
                <button v-else type="button" class="btn btn-primary" @click="startGroup(null)">{{ $t('fees.groups.add') }}</button>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <template v-else>
            <div v-if="!readyEntities.length" class="alert alert-warning" role="status">
                {{ $t('fees.heads.noBooks') }}
                <RouterLink v-if="canSeeBooks" :to="{ name: 'books' }" class="alert-link ms-1">{{ $t('fees.heads.openBooks') }}</RouterLink>
            </div>

            <AppTabs v-model="tab" :tabs="tabs">
                <template #heads>
                    <EmptyState v-if="!heads.length" icon="file" :title="$t('fees.heads.empty')" :text="$t('fees.heads.emptyHelp')" />
                    <div v-else class="card">
                        <div class="table-responsive">
                            <table class="table vm-table align-middle mb-0">
                                <caption class="visually-hidden">{{ $t('fees.heads.title') }}</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">{{ $t('fees.heads.name') }}</th>
                                        <th scope="col">{{ $t('fees.heads.group') }}</th>
                                        <th scope="col">{{ $t('fees.heads.kind') }}</th>
                                        <th scope="col">{{ $t('fees.heads.collectedFor') }}</th>
                                        <th scope="col">{{ $t('fees.heads.account') }}</th>
                                        <th scope="col">{{ $t('fees.heads.priority') }}</th>
                                        <th v-if="canManage" scope="col" class="text-end">{{ $t('fees.heads.actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="head in heads" :key="head.id" :class="{ 'text-body-secondary': head.archived }">
                                        <td>
                                            {{ head.name }}<span v-if="head.code" class="font-monospace small ms-1">({{ head.code }})</span>
                                            <span v-if="head.name_local" class="d-block small text-body-secondary">{{ head.name_local }}</span>
                                            <span v-if="head.archived" class="badge text-bg-secondary">{{ $t('fees.archived') }}</span>
                                        </td>
                                        <td>{{ groupName(head.group) }}</td>
                                        <td>
                                            {{ $t(`fees.kinds.${head.kind}`) }}
                                            <span v-if="head.is_optional" class="badge text-bg-light ms-1">{{ $t('fees.heads.optional') }}</span>
                                            <span v-if="head.is_pro_rated" class="badge text-bg-light ms-1">{{ $t('fees.heads.proRated') }}</span>
                                            <span v-if="head.gst_rate !== null" class="badge text-bg-light ms-1">{{ $t('fees.heads.gstBadge', { rate: Number(head.gst_rate) }) }}</span>
                                        </td>
                                        <td>{{ head.legal_entity.name }}<span class="d-block small text-body-secondary">{{ head.bank_account.label }}</span></td>
                                        <td class="small">{{ head.account.label }}</td>
                                        <td>{{ head.allocation_priority }}</td>
                                        <td v-if="canManage" class="text-end text-nowrap">
                                            <template v-if="!head.archived">
                                                <button type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('fees.change')}: ${head.name}`" @click="startHead(head)">{{ $t('fees.change') }}</button>
                                                <button type="button" class="btn btn-outline-secondary btn-sm" :aria-label="`${$t('fees.archive')}: ${head.name}`" :disabled="busy" @click="archiveHead(head)">{{ $t('fees.archive') }}</button>
                                            </template>
                                            <button v-else type="button" class="btn btn-outline-secondary btn-sm" :aria-label="`${$t('fees.restore')}: ${head.name}`" :disabled="busy" @click="restoreHead(head)">{{ $t('fees.restore') }}</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div v-if="heads.length" class="card mt-3">
                        <div class="card-header"><h2 class="h6 mb-0">{{ $t('fees.heads.orderTitle') }}</h2></div>
                        <div class="card-body">
                            <form v-if="canManage" class="d-flex flex-wrap align-items-end gap-2" novalidate @submit.prevent="saveOrder">
                                <SelectField v-model="order" class="mb-0 flex-grow-1" :label="$t('fees.heads.orderLabel')" :options="orderOptions" :error="errors.allocation_order" required />
                                <button type="submit" class="btn btn-outline-primary" :disabled="busy || order === savedOrder">{{ $t('fees.heads.orderSave') }}</button>
                            </form>
                            <p v-else class="mb-0">{{ $t(`fees.heads.orders.${savedOrder}`) }}</p>
                            <p class="small text-body-secondary mt-2 mb-0">{{ $t('fees.heads.orderHelp') }}</p>
                        </div>
                    </div>
                    <div v-if="heads.length" class="card mt-3">
                        <div class="card-header"><h2 class="h6 mb-0">{{ $t('fees.heads.bounceTitle') }}</h2></div>
                        <div class="card-body">
                            <form v-if="canManage" class="row g-2 align-items-end" novalidate @submit.prevent="saveBounce">
                                <div class="col-sm-6">
                                    <SelectField v-model="bounce.head" class="mb-0" :label="$t('fees.heads.bounceHead')" :options="bounceHeadOptions" :error="errors.bounce_fee_head" />
                                </div>
                                <div class="col-sm-4">
                                    <InrField v-if="bounce.head" v-model="bounce.charge" :label="$t('fees.heads.bounceCharge')" :error="errors.bounce_charge" required />
                                </div>
                                <div class="col-sm-2">
                                    <button type="submit" class="btn btn-outline-primary" :disabled="busy">{{ $t('fees.heads.bounceSave') }}</button>
                                </div>
                            </form>
                            <p v-else class="mb-0">{{ savedBounce.head ? $t('fees.heads.bounceIs', { amount: formatInr(savedBounce.charge), head: headName(savedBounce.head) }) : $t('fees.heads.bounceNone') }}</p>
                            <p class="small text-body-secondary mt-2 mb-0">{{ $t('fees.heads.bounceHelp') }}</p>
                        </div>
                    </div>
                </template>
                <template #groups>
                    <p class="small text-body-secondary">{{ $t('fees.groups.intro') }}</p>
                    <EmptyState v-if="!groups.length" icon="file" :title="$t('fees.groups.empty')" />
                    <div v-else class="card">
                        <ul class="list-group list-group-flush">
                            <li v-for="group in groups" :key="group.id" class="list-group-item d-flex align-items-center gap-2" :class="{ 'text-body-secondary': group.archived }">
                                <span class="me-auto">
                                    {{ group.name }}
                                    <span class="small text-body-secondary ms-2">{{ $t('fees.groups.heads', { count: group.heads }, group.heads) }}</span>
                                    <span v-if="group.archived" class="badge text-bg-secondary ms-1">{{ $t('fees.archived') }}</span>
                                </span>
                                <template v-if="canManage">
                                    <template v-if="!group.archived">
                                        <button type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('fees.change')}: ${group.name}`" @click="startGroup(group)">{{ $t('fees.change') }}</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" :aria-label="`${$t('fees.archive')}: ${group.name}`" :disabled="busy" @click="archiveGroup(group)">{{ $t('fees.archive') }}</button>
                                    </template>
                                    <button v-else type="button" class="btn btn-outline-secondary btn-sm" :aria-label="`${$t('fees.restore')}: ${group.name}`" :disabled="busy" @click="restoreGroup(group)">{{ $t('fees.restore') }}</button>
                                </template>
                            </li>
                        </ul>
                    </div>
                </template>
            </AppTabs>
        </template>

        <AppDrawer :open="headForm !== null" :title="headForm?.id ? $t('fees.heads.editTitle', { name: headForm.savedName }) : $t('fees.heads.add')" @close="headForm = null">
            <form v-if="headForm" id="head-form" novalidate @submit.prevent="saveHead">
                <FormErrors :errors="errors" />
                <TextField v-model="headForm.name" :label="$t('fees.heads.name')" :error="errors.name" :maxlength="80" required />
                <TextField v-model="headForm.name_local" :label="$t('fees.heads.nameLocal')" :hint="$t('fees.heads.nameLocalHint')" :error="errors.name_local" :maxlength="80" />
                <TextField v-model="headForm.code" :label="$t('fees.heads.code')" :error="errors.code" :maxlength="12" />
                <SelectField v-model="headForm.group" :label="$t('fees.heads.group')" :options="groupOptions" :placeholder="$t('fees.heads.noGroup')" :error="errors.group" />
                <SelectField v-model="headForm.kind" :label="$t('fees.heads.kind')" :options="kindOptions" :hint="$t(`fees.kindHints.${headForm.kind}`)" :error="errors.kind" required @update:model-value="kindChanged" />
                <SelectField v-model="headForm.legal_entity" :label="$t('fees.heads.collectedFor')" :options="entityOptions" :error="errors.legal_entity" required @update:model-value="entityChanged" />
                <SelectField v-model="headForm.bank_account" :label="$t('fees.heads.bankAccount')" :options="bankOptions" :placeholder="$t('fees.choose')" :error="errors.bank_account" required />
                <SelectField v-model="headForm.account" :label="$t('fees.heads.account')" :options="accountOptions" :placeholder="$t('fees.choose')" :hint="$t('fees.heads.accountHint')" :error="errors.account" required />
                <SelectField v-model="headForm.gst_rate" :label="$t('fees.heads.gst')" :options="gstOptions" :hint="$t('fees.heads.gstHint')" :error="errors.gst_rate" />
                <TextField v-model="headForm.allocation_priority" type="number" :label="$t('fees.heads.priority')" :hint="$t('fees.heads.priorityHint')" :error="errors.allocation_priority" inputmode="numeric" />
                <div class="form-check mb-2">
                    <input id="head-optional" v-model="headForm.is_optional" class="form-check-input" type="checkbox">
                    <label class="form-check-label" for="head-optional">{{ $t('fees.heads.isOptional') }}</label>
                    <div class="form-text">{{ $t('fees.heads.isOptionalHint') }}</div>
                </div>
                <div v-if="headForm.kind === 'recurring'" class="form-check mb-3">
                    <input id="head-pro-rated" v-model="headForm.is_pro_rated" class="form-check-input" type="checkbox">
                    <label class="form-check-label" for="head-pro-rated">{{ $t('fees.heads.isProRated') }}</label>
                    <div class="form-text">{{ $t('fees.heads.isProRatedHint') }}</div>
                </div>
            </form>
            <template #footer>
                <button type="submit" form="head-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="headForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="groupForm !== null" :title="groupForm?.id ? $t('fees.groups.editTitle', { name: groupForm.savedName }) : $t('fees.groups.add')" @close="groupForm = null">
            <form v-if="groupForm" id="group-form" novalidate @submit.prevent="saveGroup">
                <FormErrors :errors="errors" />
                <TextField v-model="groupForm.name" :label="$t('fees.groups.name')" :error="errors.name" :maxlength="60" required />
                <TextField v-model="groupForm.sort_order" type="number" :label="$t('fees.groups.order')" :hint="$t('fees.groups.orderHint')" :error="errors.sort_order" inputmode="numeric" />
            </form>
            <template #footer>
                <button type="submit" form="group-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="groupForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="usualForm !== null" :title="$t('fees.heads.usual')" @close="usualForm = null">
            <form v-if="usualForm" id="usual-form" novalidate @submit.prevent="addUsual">
                <p class="small">{{ $t('fees.heads.usualHelp') }}</p>
                <FormErrors :errors="errors" />
                <SelectField v-model="usualForm.legal_entity" :label="$t('fees.heads.collectedFor')" :options="entityOptions" :error="errors.legal_entity" required @update:model-value="usualForm.bank_account = firstBank($event)" />
                <SelectField v-model="usualForm.bank_account" :label="$t('fees.heads.bankAccount')" :options="usualBankOptions" :placeholder="$t('fees.choose')" :error="errors.bank_account" required />
                <fieldset>
                    <legend class="form-label fs-6">{{ $t('fees.heads.usualPick') }}</legend>
                    <div v-for="item in usual" :key="item.key" class="form-check">
                        <input :id="`usual-${item.key}`" v-model="usualForm.keys" class="form-check-input" type="checkbox" :value="item.key" :disabled="item.exists">
                        <label class="form-check-label" :for="`usual-${item.key}`">
                            {{ item.name }}
                            <span class="small text-body-secondary">· {{ item.group }} · {{ $t(`fees.kinds.${item.kind}`) }}<template v-if="item.is_optional"> · {{ $t('fees.heads.optional') }}</template></span>
                            <span v-if="item.exists" class="small text-body-secondary"> · {{ $t('fees.heads.usualExists') }}</span>
                        </label>
                    </div>
                    <div v-if="errors.keys" class="invalid-feedback d-block">{{ errors.keys }}</div>
                </fieldset>
            </form>
            <template #footer>
                <button type="submit" form="usual-form" class="btn btn-primary" :disabled="busy || !usualForm?.keys.length">{{ $t('fees.heads.usualAdd', { count: usualForm?.keys.length || 0 }) }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="usualForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { addUsualFeeHeads, archiveFeeGroup, archiveFeeHead, createFeeGroup, createFeeHead, fetchFeeHeads, saveFeeSettings, updateFeeGroup, updateFeeHead } from '@/api/fees';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import InrField from '@/components/form/InrField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppTabs from '@/components/layout/AppTabs.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatInr } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

const GST_RATES = ['0', '5', '12', '18'];

/**
 * Fees → Fee heads (decision 111): what the school charges, each head collected for a legal
 * entity, settling to one of its bank accounts and posted to an account of its books; and the
 * groups that show heads together.
 */
export default {
    name: 'FeeHeadsPage',
    components: { AppDrawer, AppTabs, EmptyState, ErrorState, FormErrors, InrField, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return { tab: 'heads', heads: [], groups: [], order: 'due_date', savedOrder: 'due_date', bounce: { head: '', charge: null }, savedBounce: { head: '', charge: null }, meta: null, loading: true, error: null, busy: false, errors: {}, headForm: null, groupForm: null, usualForm: null };
    },
    computed: {
        canManage() {
            return useSessionStore().can('fees.setup.manage');
        },
        canSeeBooks() {
            return useSessionStore().can('accounting.books.view');
        },
        tabs() {
            return [{ key: 'heads', label: this.$t('fees.heads.tab') }, { key: 'groups', label: this.$t('fees.groups.tab') }];
        },
        readyEntities() {
            return (this.meta?.entities || []).filter((e) => e.books_set_up && e.bank_accounts.length);
        },
        usual() {
            return this.meta?.usual || [];
        },
        entityOptions() {
            return this.readyEntities.map((e) => ({ value: e.id, label: e.name }));
        },
        groupOptions() {
            return this.groups.filter((g) => !g.archived || g.id === this.headForm?.group).map((g) => ({ value: g.id, label: g.name }));
        },
        bounceHeadOptions() {
            const heads = this.heads.filter((h) => !h.archived && (h.kind === 'fine' || h.kind === 'charge'));
            return [{ value: '', label: this.$t('fees.heads.bounceNoCharge') }, ...heads.map((h) => ({ value: h.id, label: h.name }))];
        },
        orderOptions() {
            return ['due_date', 'priority'].map((o) => ({ value: o, label: this.$t(`fees.heads.orders.${o}`) }));
        },
        kindOptions() {
            return this.meta.kinds.map((k) => ({ value: k, label: this.$t(`fees.kinds.${k}`) }));
        },
        gstOptions() {
            return [{ value: '', label: this.$t('fees.heads.notTaxable') }, ...GST_RATES.map((r) => ({ value: r, label: this.$t('fees.heads.gstRate', { rate: r }) }))];
        },
        bankOptions() {
            return this.entity(this.headForm?.legal_entity)?.bank_accounts.map((b) => ({ value: b.id, label: b.label })) || [];
        },
        usualBankOptions() {
            return this.entity(this.usualForm?.legal_entity)?.bank_accounts.map((b) => ({ value: b.id, label: b.label })) || [];
        },
        /** Income accounts of the entity's books, or liabilities for a deposit. */
        accountOptions() {
            const kind = this.headForm?.kind === 'deposit' ? 'liability' : 'income';
            return (this.entity(this.headForm?.legal_entity)?.accounts || []).filter((a) => a.kind === kind).map((a) => ({ value: a.id, label: a.label }));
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
                this.show(await fetchFeeHeads());
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        show(answer) {
            this.heads = answer.data.heads;
            this.groups = answer.data.groups;
            this.order = this.savedOrder = answer.data.allocation_order;
            this.savedBounce = { head: answer.data.bounce_fee_head || '', charge: answer.data.bounce_charge };
            this.bounce = { ...this.savedBounce };
            this.meta = answer.meta;
        },
        formatInr,
        headName(id) {
            return this.heads.find((h) => h.id === id)?.name || '';
        },
        saveOrder() {
            return this.saveSettings({ allocation_order: this.order, bounce_fee_head: this.savedBounce.head || null, bounce_charge: this.savedBounce.head ? this.savedBounce.charge : null }, 'fees.heads.orderSaved');
        },
        saveBounce() {
            return this.saveSettings({ allocation_order: this.savedOrder, bounce_fee_head: this.bounce.head || null, bounce_charge: this.bounce.head ? this.bounce.charge : null }, 'fees.heads.bounceSaved');
        },
        async saveSettings(body, saved) {
            this.busy = true;
            this.errors = {};
            try {
                this.show(await saveFeeSettings(body));
                notifySuccess(this.$t(saved));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        entity(id) {
            return this.meta?.entities.find((e) => e.id === id) || null;
        },
        firstBank(entityId) {
            return this.entity(entityId)?.bank_accounts[0]?.id || '';
        },
        groupName(id) {
            return this.groups.find((g) => g.id === id)?.name || '—';
        },
        startHead(head) {
            this.errors = {};
            const entity = head?.legal_entity.id || this.readyEntities[0]?.id || '';
            this.headForm = head
                ? {
                    id: head.id, savedName: head.name, name: head.name, name_local: head.name_local || '', code: head.code || '', group: head.group || '',
                    kind: head.kind, legal_entity: entity, bank_account: head.bank_account.id, account: head.account.id, gst_rate: head.gst_rate === null ? '' : String(Number(head.gst_rate)),
                    is_optional: head.is_optional, is_pro_rated: head.is_pro_rated, allocation_priority: String(head.allocation_priority),
                }
                : {
                    id: null, name: '', name_local: '', code: '', group: '', kind: 'recurring', legal_entity: entity, bank_account: this.firstBank(entity), account: '',
                    gst_rate: '', is_optional: false, is_pro_rated: false, allocation_priority: '100',
                };
        },
        kindChanged() {
            this.headForm.account = '';
            if (this.headForm.kind !== 'recurring') this.headForm.is_pro_rated = false;
        },
        entityChanged() {
            this.headForm.bank_account = this.firstBank(this.headForm.legal_entity);
            this.headForm.account = '';
        },
        async saveHead() {
            const form = this.headForm;
            const body = {
                name: form.name, name_local: form.name_local || null, code: form.code || null, group: form.group || null, kind: form.kind,
                legal_entity: form.legal_entity, bank_account: form.bank_account, account: form.account, gst_rate: form.gst_rate === '' ? null : form.gst_rate,
                is_optional: form.is_optional, is_pro_rated: form.is_pro_rated, allocation_priority: form.allocation_priority === '' ? null : Number(form.allocation_priority),
            };
            await this.submit(() => (form.id ? updateFeeHead(form.id, body) : createFeeHead(body)), this.$t('fees.heads.saved', { name: form.name }), () => { this.headForm = null; });
        },
        startGroup(group) {
            this.errors = {};
            this.groupForm = group ? { id: group.id, savedName: group.name, name: group.name, sort_order: String(group.sort_order) } : { id: null, name: '', sort_order: '' };
        },
        async saveGroup() {
            const form = this.groupForm;
            const body = { name: form.name, sort_order: form.sort_order === '' ? null : Number(form.sort_order) };
            await this.submit(() => (form.id ? updateFeeGroup(form.id, body) : createFeeGroup(body)), this.$t('fees.groups.saved', { name: form.name }), () => { this.groupForm = null; });
        },
        startUsual() {
            this.errors = {};
            const entity = this.readyEntities[0]?.id || '';
            this.usualForm = { legal_entity: entity, bank_account: this.firstBank(entity), keys: this.usual.filter((u) => !u.exists && !u.is_optional).map((u) => u.key) };
        },
        async addUsual() {
            const form = this.usualForm;
            this.busy = true;
            this.errors = {};
            try {
                const answer = await addUsualFeeHeads(form.legal_entity, form.bank_account, form.keys);
                this.show(answer);
                this.usualForm = null;
                const { added, skipped } = answer.result;
                notifySuccess(this.$t('fees.heads.usualAdded', { count: added.length }, added.length));
                if (skipped.length) notifyError(this.$t('fees.heads.usualSkipped', { names: skipped.join(', ') }));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async submit(action, message, done) {
            this.busy = true;
            this.errors = {};
            try {
                this.show(await action());
                done();
                notifySuccess(message);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async toggle(action, message) {
            this.busy = true;
            try {
                this.show(await action());
                notifySuccess(message);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        archiveHead(head) {
            return this.toggle(() => archiveFeeHead(head.id), this.$t('fees.archivedNamed', { name: head.name }));
        },
        restoreHead(head) {
            return this.toggle(() => archiveFeeHead(head.id, true), this.$t('fees.restoredNamed', { name: head.name }));
        },
        archiveGroup(group) {
            return this.toggle(() => archiveFeeGroup(group.id), this.$t('fees.archivedNamed', { name: group.name }));
        },
        restoreGroup(group) {
            return this.toggle(() => archiveFeeGroup(group.id, true), this.$t('fees.restoredNamed', { name: group.name }));
        },
    },
};
</script>
