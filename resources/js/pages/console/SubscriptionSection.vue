<template>
    <section class="card mb-4" aria-labelledby="subscription-heading">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <h2 id="subscription-heading" class="h5 mb-0">{{ $t('console.subscription.title') }}</h2>
                <div v-if="canManage && data" class="d-flex flex-wrap gap-2">
                    <template v-if="current">
                        <button type="button" class="btn btn-outline-primary btn-sm" @click="open('change')">{{ $t('console.subscription.change') }}</button>
                        <button v-if="!current.ends_on" type="button" class="btn btn-outline-primary btn-sm" @click="open('trial')">{{ $t('console.subscription.lengthenTrial') }}</button>
                        <button type="button" class="btn btn-primary btn-sm" @click="open('renew')">{{ current.ends_on ? $t('console.subscription.renew') : $t('console.subscription.activate') }}</button>
                        <button type="button" class="btn btn-outline-danger btn-sm" @click="open('cancel')">{{ $t('console.subscription.cancel') }}</button>
                    </template>
                    <template v-else>
                        <button v-if="lastExpired" type="button" class="btn btn-outline-primary btn-sm" @click="open('renew')">{{ $t('console.subscription.renew') }}</button>
                        <button type="button" class="btn btn-primary btn-sm" @click="open('start')">{{ $t('console.subscription.start') }}</button>
                    </template>
                </div>
            </div>

            <LoadingState v-if="loading" :rows="3" />
            <ErrorState v-else-if="error" :message="error" @retry="load" />

            <template v-else-if="data">
                <dl v-if="current" class="row mb-3">
                    <dt class="col-sm-3">{{ $t('console.subscription.plan') }}</dt>
                    <dd class="col-sm-9">
                        {{ current.plan.name }}
                        <StatusBadge :status="current.status" class="ms-1" />
                    </dd>
                    <dt class="col-sm-3">{{ $t('console.subscription.price') }}</dt>
                    <dd class="col-sm-9">{{ formatInr(current.price) }} {{ $t(`plans.units.${current.billing_unit}`) }}</dd>
                    <dt class="col-sm-3">{{ $t('console.subscription.startedOn') }}</dt>
                    <dd class="col-sm-9">{{ formatDate(current.starts_on) }}</dd>
                    <template v-if="current.ends_on">
                        <dt class="col-sm-3">{{ $t('console.subscription.paidUntil') }}</dt>
                        <dd class="col-sm-9">{{ formatDate(current.ends_on) }}</dd>
                    </template>
                    <template v-else>
                        <dt class="col-sm-3">{{ $t('console.subscription.trialEnds') }}</dt>
                        <dd class="col-sm-9">{{ formatDate(current.trial_ends_on) }}</dd>
                    </template>
                    <template v-if="current.grace_ends_on">
                        <dt class="col-sm-3">{{ $t('console.subscription.graceEnds') }}</dt>
                        <dd class="col-sm-9">{{ formatDate(current.grace_ends_on) }} <span class="small text-body-secondary">{{ $t('console.subscription.graceEffect') }}</span></dd>
                    </template>
                </dl>
                <p v-else-if="!data.managed" class="alert alert-warning">{{ $t('console.subscription.noPlan') }}</p>
                <p v-else class="alert alert-secondary">
                    {{ $t('console.subscription.ended', { plan: data.history[0].plan.name, status: $t(`console.statuses.${data.history[0].status}`), date: formatDate(data.history[0].ended_on) }) }}
                </p>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('console.subscription.featuresCaption') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('console.subscription.feature') }}</th>
                                <th scope="col">{{ $t('console.subscription.inPlan') }}</th>
                                <th scope="col">{{ $t('console.subscription.setHere') }}</th>
                                <th scope="col">{{ $t('console.subscription.inForce') }}</th>
                                <th scope="col" class="text-end">{{ $t('console.subscription.used') }}</th>
                                <th v-if="canManage && data.managed" scope="col" class="text-end">{{ $t('console.columns.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in data.features" :key="row.key">
                                <th scope="row" class="fw-normal">{{ $t(`plans.features.${row.key}`) }}</th>
                                <td>{{ value(row, row.plan) }}</td>
                                <td>
                                    <div v-if="row.override">
                                        {{ $t('console.subscription.wholeOrganization') }}: <strong>{{ value(row, row.override.value) }}</strong>
                                        <span class="d-block small text-body-secondary">{{ row.override.reason }}</span>
                                    </div>
                                    <div v-for="o in row.school_overrides" :key="o.school.id">
                                        {{ o.school.name }}: <strong>{{ value(row, o.value) }}</strong>
                                        <span class="d-block small text-body-secondary">{{ o.reason }}</span>
                                    </div>
                                    <span v-if="!row.override && !row.school_overrides.length" class="text-body-secondary">—</span>
                                </td>
                                <td>
                                    <strong :class="overLimit(row) ? 'text-danger' : ''">{{ value(row, row.effective) }}</strong>
                                    <span v-if="overLimit(row)" class="d-block small text-danger">{{ $t('console.subscription.overLimit') }}</span>
                                </td>
                                <td class="text-end">{{ row.kind === 'limit' ? used(row) : '' }}</td>
                                <td v-if="canManage && data.managed" class="text-end">
                                    <button type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('console.subscription.setDifferently')}: ${$t(`plans.features.${row.key}`)}`" @click="openOverride(row)">
                                        {{ $t('console.subscription.setDifferently') }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <details v-if="data.history.length > (current ? 1 : 0)" class="mt-3">
                    <summary>{{ $t('console.subscription.history') }}</summary>
                    <ul class="mt-2 mb-0">
                        <li v-for="s in data.history" :key="s.id">
                            {{ s.plan.name }} · {{ $t(`console.statuses.${s.status}`) }} · {{ formatDate(s.starts_on) }} – {{ s.ended_on ? formatDate(s.ended_on) : '…' }}
                        </li>
                    </ul>
                </details>
            </template>
        </div>

        <AppModal :open="form !== null" :title="form ? $t(`console.subscription.titles.${form.kind}`) : ''" @close="form = null">
            <form v-if="form" id="subscription-form" novalidate @submit.prevent="submit">
                <FormErrors :errors="errors" />

                <template v-if="form.kind === 'start' || form.kind === 'change'">
                    <SelectField v-model="form.plan" :label="$t('console.subscription.plan')" :options="planOptions" :error="errors.plan" required />
                    <InrField v-model="form.price" :label="$t('console.subscription.price')" :hint="$t('console.subscription.priceHint', { price: planPrice })" :error="errors.price" />
                </template>

                <fieldset v-if="form.kind === 'start'" class="mb-3">
                    <legend class="form-label fs-6">{{ $t('console.subscription.how') }}</legend>
                    <div class="form-check">
                        <input id="start-trial" v-model="form.mode" class="form-check-input" type="radio" value="trial">
                        <label class="form-check-label" for="start-trial">{{ $t('console.subscription.asTrial', { days: selectedPlan?.trial_days ?? 0 }) }}</label>
                    </div>
                    <div class="form-check">
                        <input id="start-paid" v-model="form.mode" class="form-check-input" type="radio" value="paid">
                        <label class="form-check-label" for="start-paid">{{ $t('console.subscription.asPaid') }}</label>
                    </div>
                </fieldset>

                <DateField v-if="form.kind === 'renew' || (form.kind === 'start' && form.mode === 'paid')" v-model="form.ends_on" :label="$t('console.subscription.paidUntil')" :error="errors.ends_on" required />
                <DateField v-if="form.kind === 'trial'" v-model="form.trial_ends_on" :label="$t('console.subscription.trialEnds')" :error="errors.trial_ends_on" required />
                <p v-if="form.kind === 'cancel'" class="text-danger">{{ $t('console.subscription.cancelEffect') }}</p>

                <template v-if="form.kind === 'override'">
                    <p class="fw-semibold mb-2">{{ $t(`plans.features.${form.row.key}`) }}</p>
                    <SelectField v-if="form.row.kind === 'flag'" v-model="form.school" :label="$t('console.subscription.appliesTo')" :options="placeOptions" :error="errors.school" />
                    <p v-else class="small text-body-secondary">{{ $t('console.subscription.limitWhole') }}</p>
                    <SelectField v-if="form.row.kind === 'flag'" v-model="form.value" :label="$t('console.subscription.value')" :options="flagOptions" :error="errors.value" required />
                    <div v-else class="mb-3">
                        <label for="override-limit" class="form-label">{{ $t('console.subscription.value') }}</label>
                        <div class="d-flex align-items-center gap-3">
                            <input id="override-limit" v-model="form.limit" type="number" min="0" inputmode="numeric" class="form-control w-auto" :class="{ 'is-invalid': errors.value }" :disabled="form.unlimited">
                            <div class="form-check mb-0">
                                <input id="override-unlimited" v-model="form.unlimited" class="form-check-input" type="checkbox">
                                <label class="form-check-label" for="override-unlimited">{{ $t('plans.noLimit') }}</label>
                            </div>
                        </div>
                        <div v-if="errors.value" class="invalid-feedback d-block">{{ errors.value }}</div>
                    </div>
                </template>

                <div class="mb-3">
                    <label for="subscription-reason" class="form-label">{{ $t('console.organization.reason') }}<span class="text-danger" aria-hidden="true"> *</span></label>
                    <textarea id="subscription-reason" v-model="form.reason" class="form-control" :class="{ 'is-invalid': errors.reason }" rows="2" maxlength="500" required />
                    <div v-if="errors.reason" class="invalid-feedback">{{ errors.reason }}</div>
                </div>
            </form>
            <template #footer>
                <button type="submit" form="subscription-form" class="btn" :class="form?.kind === 'cancel' ? 'btn-danger' : 'btn-primary'" :disabled="busy">
                    {{ form ? $t(`console.subscription.titles.${form.kind}`) : '' }}
                </button>
                <button v-if="form?.kind === 'override' && hasOverride" type="button" class="btn btn-outline-danger" :disabled="busy" @click="removeOverride">{{ $t('console.subscription.backToPlan') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </section>
</template>

<script>
import { errorMessage } from '@/api/client';
import {
    cancelSubscription, changeSubscription, fetchPlans, fetchSubscription, removeFeatureOverride, renewSubscription, setFeatureOverride, startSubscription,
} from '@/api/console';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import InrField from '@/components/form/InrField.vue';
import SelectField from '@/components/form/SelectField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate, formatInr } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';
import StatusBadge from './StatusBadge.vue';
import { fieldErrors } from './console';
import { featureValue, usedValue } from './plans';

/** An organization's subscription, what its plan allows, and the changes staff make to it (decision 73). */
export default {
    name: 'SubscriptionSection',
    components: { AppModal, DateField, ErrorState, FormErrors, InrField, LoadingState, SelectField, StatusBadge },
    props: {
        organizationId: { type: String, required: true },
        schools: { type: Array, required: true },
    },
    emits: ['changed'],
    data() {
        return { data: null, plans: [], loading: true, error: null, form: null, errors: {}, busy: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('platform.subscription.manage');
        },
        current() {
            return this.data?.subscription ?? null;
        },
        lastExpired() {
            return !this.current && this.data?.history[0]?.status === 'expired';
        },
        planOptions() {
            return this.plans.filter((p) => p.is_active).map((p) => ({ value: p.id, label: `${p.name} · ${formatInr(p.price)}` }));
        },
        selectedPlan() {
            return this.plans.find((p) => p.id === this.form?.plan) ?? null;
        },
        planPrice() {
            return this.selectedPlan ? formatInr(this.selectedPlan.price) : '—';
        },
        placeOptions() {
            return [{ value: '', label: this.$t('console.subscription.wholeOrganization') }, ...this.schools.map((s) => ({ value: s.id, label: s.name }))];
        },
        flagOptions() {
            return [{ value: 'on', label: this.$t('plans.included') }, { value: 'off', label: this.$t('plans.notIncluded') }];
        },
        hasOverride() {
            if (this.form?.kind !== 'override') return false;
            const { row, school } = this.form;
            return school ? row.school_overrides.some((o) => o.school.id === school) : row.override !== null;
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        formatInr,
        value(row, v) {
            return featureValue(this.$t, row.kind, v, row.key);
        },
        used(row) {
            return usedValue(this.$t, row.key, row.used);
        },
        overLimit(row) {
            return row.kind === 'limit' && row.effective !== null && row.used !== null && row.used > row.effective;
        },
        async load() {
            this.loading = !this.data;
            this.error = null;
            try {
                this.data = await fetchSubscription(this.organizationId);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        async open(kind) {
            if ((kind === 'start' || kind === 'change') && !this.plans.length) {
                this.plans = (await fetchPlans()).data;
            }
            this.errors = {};
            this.form = {
                kind,
                plan: kind === 'change' ? this.current.plan.id : '',
                price: null,
                mode: 'trial',
                ends_on: null,
                trial_ends_on: this.current?.trial_ends_on ?? null,
                reason: '',
            };
        },
        openOverride(row) {
            this.errors = {};
            const limit = row.override ? row.override.value : row.plan;
            this.form = { kind: 'override', row, school: '', value: row.effective ? 'on' : 'off', limit: limit ?? 0, unlimited: limit === null, reason: '' };
        },
        async run(change, done) {
            this.busy = true;
            this.errors = {};
            try {
                this.data = await change();
                notifySuccess(done);
                this.form = null;
                this.$emit('changed');
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        submit() {
            const f = this.form;
            const id = this.organizationId;
            const done = this.$t('console.subscription.done');
            if (f.kind === 'start') return this.run(() => startSubscription(id, { plan: f.plan, mode: f.mode, ends_on: f.mode === 'paid' ? f.ends_on : null, price: f.price || null, reason: f.reason }), done);
            if (f.kind === 'change') return this.run(() => changeSubscription(id, { plan: f.plan, price: f.price || null, reason: f.reason }), done);
            if (f.kind === 'trial') return this.run(() => changeSubscription(id, { trial_ends_on: f.trial_ends_on, reason: f.reason }), done);
            if (f.kind === 'renew') return this.run(() => renewSubscription(id, f.ends_on, f.reason), done);
            if (f.kind === 'cancel') return this.run(() => cancelSubscription(id, f.reason), done);
            const value = f.row.kind === 'flag' ? f.value === 'on' : (f.unlimited ? null : Number(f.limit));
            return this.run(() => setFeatureOverride(id, { feature: f.row.key, school: f.school || null, value, reason: f.reason }), done);
        },
        removeOverride() {
            const f = this.form;
            return this.run(() => removeFeatureOverride(this.organizationId, { feature: f.row.key, school: f.school || null, reason: f.reason }), this.$t('console.subscription.done'));
        },
    },
};
</script>
