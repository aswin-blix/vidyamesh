<template>
    <div>
        <PageHeader :title="$t('billing.title')" :subtitle="$t('billing.intro')" />

        <LoadingState v-if="loading" :rows="4" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />

        <template v-else-if="data">
            <EmptyState v-if="!data.subscription" icon="file" :title="data.managed ? $t('billing.ended') : $t('billing.noPlan')" />

            <dl v-else class="row mb-4">
                <dt class="col-sm-3">{{ $t('billing.plan') }}</dt>
                <dd class="col-sm-9">{{ data.subscription.plan.name }} <span class="badge text-bg-light border ms-1">{{ $t(`billing.statuses.${data.subscription.status}`) }}</span></dd>
                <dt class="col-sm-3">{{ $t('billing.price') }}</dt>
                <dd class="col-sm-9">{{ formatInr(data.subscription.price) }} {{ $t(`plans.units.${data.subscription.billing_unit}`) }}</dd>
                <template v-if="data.subscription.ends_on">
                    <dt class="col-sm-3">{{ $t('billing.paidUntil') }}</dt>
                    <dd class="col-sm-9">{{ formatDate(data.subscription.ends_on) }}</dd>
                </template>
                <template v-else>
                    <dt class="col-sm-3">{{ $t('billing.trialEnds') }}</dt>
                    <dd class="col-sm-9">{{ formatDate(data.subscription.trial_ends_on) }}</dd>
                </template>
                <template v-if="data.subscription.grace_ends_on">
                    <dt class="col-sm-3">{{ $t('billing.readOnlyFrom') }}</dt>
                    <dd class="col-sm-9 text-danger">{{ formatDate(nextDay(data.subscription.grace_ends_on)) }}</dd>
                </template>
            </dl>

            <div v-if="data.managed" class="table-responsive">
                <table class="table align-middle">
                    <caption class="visually-hidden">{{ $t('billing.includes') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('billing.feature') }}</th>
                            <th scope="col">{{ $t('billing.yourPlan') }}</th>
                            <th scope="col" class="text-end">{{ $t('billing.used') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in data.features" :key="row.key">
                            <th scope="row" class="fw-normal">{{ $t(`plans.features.${row.key}`) }}</th>
                            <td>
                                {{ value(row) }}
                                <span v-for="s in row.schools || []" :key="s.name" class="d-block small text-body-secondary">
                                    {{ s.name }}: {{ s.effective ? $t('plans.included') : $t('plans.notIncluded') }}
                                </span>
                            </td>
                            <td class="text-end">{{ row.kind === 'limit' ? used(row) : '' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="small text-body-secondary">{{ $t('billing.contact') }}</p>
        </template>
    </div>
</template>

<script>
import { fetchOwnSubscription } from '@/api/billing';
import { errorMessage } from '@/api/client';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { featureValue, usedValue } from '@/pages/console/plans';
import { formatDate, formatInr } from '@/utils/format';

/** The organization's plan, what it includes, how much is used and when it ends (decision 73). */
export default {
    name: 'SubscriptionPage',
    components: { EmptyState, ErrorState, LoadingState, PageHeader },
    data() {
        return { data: null, loading: true, error: null };
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        formatInr,
        value(row) {
            return featureValue(this.$t, row.kind, row.effective, row.key);
        },
        used(row) {
            return usedValue(this.$t, row.key, row.used);
        },
        /** The day after an ISO date: grace ends on a date, read-only starts the next morning. */
        nextDay(iso) {
            const [y, m, d] = iso.split('-').map(Number);
            return new Date(Date.UTC(y, m - 1, d + 1)).toISOString().slice(0, 10);
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.data = await fetchOwnSubscription();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>
