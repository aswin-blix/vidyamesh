<template>
    <div>
        <PageHeader :title="$t('console.plans.title')" :subtitle="$t('console.plans.intro')">
            <template #actions>
                <button v-can="'platform.plan.manage'" type="button" class="btn btn-primary" @click="startEdit(null)">{{ $t('console.plans.add') }}</button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :rows="plans"
            :total="plans.length"
            :per-page="100"
            :loading="loading"
            :error="error"
            :caption="$t('console.plans.title')"
            storage-key="console.plans"
            @retry="load"
        >
            <template #cell-name="{ row }">
                <span class="fw-semibold">{{ row.name }}</span>
                <span v-if="row.is_sample" class="badge text-bg-light border ms-1">{{ $t('console.plans.sample') }}</span>
                <code class="d-block small">{{ row.code }}</code>
            </template>
            <template #cell-price="{ row }">
                {{ formatInr(row.price) }}
                <span class="d-block small text-body-secondary">{{ $t(`plans.units.${row.billing_unit}`) }}</span>
            </template>
            <template #cell-features="{ row }">
                <ul class="list-unstyled small mb-0">
                    <li v-for="feature in features" :key="feature.key">
                        {{ $t(`plans.features.${feature.key}`) }}: <strong>{{ featureValue(feature, row.features[feature.key]) }}</strong>
                    </li>
                </ul>
            </template>
            <template #cell-is_active="{ row }">
                <span class="badge" :class="row.is_active ? 'text-bg-success' : 'text-bg-secondary'">{{ row.is_active ? $t('console.plans.onSale') : $t('console.plans.retired') }}</span>
            </template>
            <template #cell-actions="{ row }">
                <div v-if="canManage" class="d-flex gap-2 justify-content-end">
                    <button type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('console.plans.edit')}: ${row.name}`" @click="startEdit(row)">{{ $t('console.plans.edit') }}</button>
                    <button v-if="!row.ever_used" type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('console.plans.delete')}: ${row.name}`" @click="remove(row)">{{ $t('console.plans.delete') }}</button>
                </div>
            </template>
            <template #empty>
                <EmptyState icon="grid" :title="$t('console.plans.empty')" />
            </template>
        </DataTable>

        <AppDrawer :open="form !== null" :title="form?.id ? $t('console.plans.editTitle') : $t('console.plans.add')" @close="form = null">
            <form v-if="form" id="plan-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <TextField v-model="form.name" :label="$t('console.plans.name')" :maxlength="100" :error="errors.name" required />
                <TextField v-if="!form.id" v-model="form.code" :label="$t('console.plans.code')" :hint="$t('console.plans.codeHint')" :maxlength="40" :error="errors.code" required />
                <TextField v-model="form.description" :label="$t('console.plans.description')" :maxlength="500" :error="errors.description" />
                <SelectField v-model="form.billing_unit" :label="$t('console.plans.unit')" :options="unitOptions" :error="errors.billing_unit" required />
                <InrField v-model="form.price" :label="$t('console.plans.price')" :error="errors.price" required />
                <TextField v-model="form.trial_days" type="number" inputmode="numeric" :label="$t('console.plans.trialDays')" :error="errors.trial_days" required />
                <div class="form-check mb-2">
                    <input id="plan-sample" v-model="form.is_sample" class="form-check-input" type="checkbox">
                    <label class="form-check-label" for="plan-sample">{{ $t('console.plans.isSample') }}</label>
                </div>
                <div class="form-check mb-3">
                    <input id="plan-active" v-model="form.is_active" class="form-check-input" type="checkbox">
                    <label class="form-check-label" for="plan-active">{{ $t('console.plans.isActive') }}</label>
                </div>

                <fieldset>
                    <legend class="h6">{{ $t('console.plans.includes') }}</legend>
                    <div v-for="feature in features" :key="feature.key" class="mb-3">
                        <div v-if="feature.kind === 'flag'" class="form-check">
                            <input :id="`feature-${feature.key}`" v-model="form.features[feature.key].enabled" class="form-check-input" type="checkbox">
                            <label class="form-check-label" :for="`feature-${feature.key}`">{{ $t(`plans.features.${feature.key}`) }}</label>
                        </div>
                        <template v-else>
                            <label :for="`feature-${feature.key}`" class="form-label">{{ $t(`plans.features.${feature.key}`) }}</label>
                            <div class="d-flex align-items-center gap-3">
                                <input
                                    :id="`feature-${feature.key}`"
                                    v-model="form.features[feature.key].limit"
                                    type="number"
                                    min="0"
                                    inputmode="numeric"
                                    class="form-control w-auto"
                                    :class="{ 'is-invalid': errors[`features.${feature.key}.limit`] }"
                                    :disabled="form.features[feature.key].unlimited"
                                >
                                <div class="form-check mb-0">
                                    <input :id="`feature-${feature.key}-unlimited`" v-model="form.features[feature.key].unlimited" class="form-check-input" type="checkbox">
                                    <label class="form-check-label" :for="`feature-${feature.key}-unlimited`">{{ $t('plans.noLimit') }}</label>
                                </div>
                            </div>
                            <div v-if="errors[`features.${feature.key}.limit`]" class="invalid-feedback d-block">{{ errors[`features.${feature.key}.limit`] }}</div>
                        </template>
                    </div>
                </fieldset>
            </form>
            <template #footer>
                <button type="submit" form="plan-form" class="btn btn-primary" :disabled="saving">{{ $t('console.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { createPlan, deletePlan, fetchPlans, updatePlan } from '@/api/console';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import InrField from '@/components/form/InrField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { formatInr } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import { featureValue } from './plans';
import { fieldErrors } from './console';

/** Console → Plans: what the platform sells, with features and limits (decision 73). */
export default {
    name: 'PlansPage',
    components: { AppDrawer, DataTable, EmptyState, FormErrors, InrField, PageHeader, SelectField, TextField },
    data() {
        return { plans: [], features: [], loading: true, error: null, form: null, errors: {}, saving: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('platform.plan.manage');
        },
        columns() {
            return [
                { key: 'name', label: this.$t('console.plans.name'), required: true },
                { key: 'price', label: this.$t('console.plans.price'), align: 'end' },
                { key: 'trial_days', label: this.$t('console.plans.trialDays'), align: 'end' },
                { key: 'features', label: this.$t('console.plans.includes') },
                { key: 'organizations', label: this.$t('console.plans.organizations'), align: 'end' },
                { key: 'is_active', label: this.$t('console.columns.status') },
                ...(this.canManage ? [{ key: 'actions', label: this.$t('console.columns.actions'), align: 'end' }] : []),
            ];
        },
        unitOptions() {
            return ['per_student_year', 'per_year'].map((u) => ({ value: u, label: this.$t(`plans.units.${u}`) }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatInr,
        featureValue(feature, value) {
            return featureValue(this.$t, feature.kind, value, feature.key);
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchPlans();
                this.plans = result.data;
                this.features = result.meta.features;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startEdit(plan) {
            const features = Object.fromEntries(this.features.map((f) => {
                const value = plan ? plan.features[f.key] : (f.kind === 'flag' ? false : 0);
                return [f.key, f.kind === 'flag' ? { enabled: Boolean(value) } : { limit: value ?? 0, unlimited: value === null }];
            }));
            this.form = plan
                ? { id: plan.id, name: plan.name, description: plan.description ?? '', billing_unit: plan.billing_unit, price: plan.price, trial_days: plan.trial_days, is_sample: plan.is_sample, is_active: plan.is_active, features }
                : { id: null, name: '', code: '', description: '', billing_unit: 'per_student_year', price: null, trial_days: 30, is_sample: false, is_active: true, features };
            this.errors = {};
        },
        async save() {
            const { id, features, ...rest } = this.form;
            const payload = {
                ...rest,
                description: rest.description || null,
                trial_days: Number(rest.trial_days),
                features: Object.fromEntries(this.features.map((f) => {
                    const value = features[f.key];
                    return [f.key, f.kind === 'flag' ? { enabled: value.enabled } : { limit: value.unlimited ? null : Number(value.limit) }];
                })),
            };
            this.saving = true;
            this.errors = {};
            try {
                if (id) await updatePlan(id, payload);
                else await createPlan(payload);
                notifySuccess(this.$t('console.saved'));
                this.form = null;
                await this.load();
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.saving = false;
            }
        },
        async remove(plan) {
            const ok = await confirmAction({
                title: this.$t('console.plans.deleteTitle', { name: plan.name }),
                message: this.$t('console.plans.deleteMessage'),
                confirmLabel: this.$t('console.plans.delete'),
                danger: true,
            });
            if (!ok) return;
            try {
                await deletePlan(plan.id);
                notifySuccess(this.$t('console.plans.deleted', { name: plan.name }));
                await this.load();
            } catch (error) {
                notifyError(fieldErrors(error, this.$t('errors.generic')).plan || errorMessage(error) || this.$t('errors.generic'));
            }
        },
    },
};
</script>
