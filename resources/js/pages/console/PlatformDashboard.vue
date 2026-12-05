<template>
    <section v-if="!hidden" class="mb-4" aria-labelledby="platform-dashboard">
        <h2 id="platform-dashboard" class="visually-hidden">{{ $t('console.dashboard.title') }}</h2>
        <ErrorState v-if="error" :message="error" @retry="load" />

        <template v-else>
            <div class="row g-3 mb-3">
                <template v-if="loading || data.organizations">
                    <div class="col-6 col-lg-3">
                        <StatCard :label="$t('console.dashboard.organizations')" :loading="loading" :value="count(liveOrganizations)" :hint="data?.organizations ? $t('console.dashboard.organizationsHint', { suspended: data.organizations.organizations.suspended + data.organizations.organizations.leaving, pending: data.organizations.organizations.pending }) : null" :to="{ name: 'console-organizations' }" />
                    </div>
                    <div class="col-6 col-lg-3">
                        <StatCard :label="$t('console.dashboard.schools')" :loading="loading" :value="count(data?.organizations?.schools.active)" :hint="data?.organizations ? $t('console.dashboard.schoolsHint', { setup: data.organizations.schools.setup }) : null" :to="{ name: 'console-organizations' }" />
                    </div>
                </template>
                <template v-if="data?.subscriptions">
                    <div class="col-6 col-lg-3">
                        <StatCard :label="$t('console.dashboard.paying')" :value="count(data.subscriptions.current.active + data.subscriptions.current.grace)" :hint="$t('console.dashboard.payingHint', { trial: data.subscriptions.current.trial, grace: data.subscriptions.current.grace })" :to="{ name: 'console-organizations' }" />
                    </div>
                    <div class="col-6 col-lg-3">
                        <StatCard :label="$t('console.dashboard.arr')" :value="formatInr(data.subscriptions.arr, { paise: false })" :hint="arrHint" :to="{ name: 'console-organizations' }" />
                    </div>
                    <div class="col-6 col-lg-3">
                        <StatCard :label="$t('console.dashboard.churned', { days: data.subscriptions.churn_days })" :value="count(data.subscriptions.churned)" :tone="data.subscriptions.churned ? 'danger' : 'muted'" :hint="$t('console.dashboard.churnedHint', { trials: data.subscriptions.trials_lost, lapsed: data.subscriptions.lapsed })" :to="{ name: 'console-organizations' }" />
                    </div>
                </template>
                <div v-if="data?.signups" class="col-6 col-lg-3">
                    <StatCard :label="$t('console.dashboard.signups')" :value="count(data.signups.waiting)" :tone="data.signups.waiting ? 'warning' : 'muted'" :hint="data.signups.oldest_waiting ? $t('console.dashboard.oldestWaiting', { date: formatDateTime(data.signups.oldest_waiting) }) : $t('console.dashboard.changesRequested', { count: data.signups.changes_requested })" :to="{ name: 'console-signups' }" />
                </div>
                <div v-if="data?.implementation" class="col-6 col-lg-3">
                    <StatCard :label="$t('console.dashboard.settingUp')" :value="count(data.implementation.schools)" :tone="data.implementation.overdue ? 'danger' : 'muted'" :hint="$t('console.dashboard.settingUpHint', { blocking: data.implementation.blocking_open, overdue: data.implementation.overdue })" :to="{ name: 'console-implementation' }" />
                </div>
                <div v-if="data?.support" class="col-6 col-lg-3">
                    <StatCard :label="$t('console.dashboard.support')" :value="count(data.support.running)" :hint="$t('console.dashboard.supportHint', { count: data.support.last_30_days })" :to="{ name: 'console-support-sessions' }" />
                </div>
            </div>

            <div v-if="data?.subscriptions" class="card mb-3">
                <div class="card-body pb-0">
                    <h3 class="h6 mb-1">{{ $t('console.dashboard.ending') }}</h3>
                    <p class="small text-body-secondary mb-2">{{ $t('console.dashboard.endingHelp') }}</p>
                </div>
                <p v-if="!data.subscriptions.ending.length" class="card-body pt-0 mb-0 text-body-secondary">{{ $t('console.dashboard.endingNone') }}</p>
                <div v-else class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('console.dashboard.ending') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('console.columns.organization') }}</th>
                                <th scope="col">{{ $t('console.columns.plan') }}</th>
                                <th scope="col">{{ $t('console.columns.status') }}</th>
                                <th scope="col">{{ $t('console.dashboard.endsOn') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in data.subscriptions.ending" :key="row.organization.id">
                                <td><router-link :to="{ name: 'console-organization', params: { id: row.organization.id } }">{{ row.organization.name }}</router-link></td>
                                <td>{{ row.plan }}</td>
                                <td><StatusBadge :status="row.status" /></td>
                                <td>{{ row.on ? formatDate(row.on) : '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="data.subscriptions.ending_count > data.subscriptions.ending.length" class="card-body small text-body-secondary mb-0">
                    {{ $t('console.dashboard.endingMore', { count: data.subscriptions.ending_count - data.subscriptions.ending.length }) }}
                </p>
            </div>

            <div v-if="data?.usage" class="card">
                <div class="card-body pb-0">
                    <h3 class="h6 mb-1">{{ $t('console.dashboard.usage') }}</h3>
                    <p class="small text-body-secondary mb-2">
                        {{ data.usage.up_to ? $t('console.dashboard.usageUpTo', { date: formatDate(data.usage.up_to) }) : $t('console.dashboard.usageNotYet') }}
                    </p>
                </div>
                <p v-if="data.usage.up_to && !usageRows.length" class="card-body pt-0 mb-0 text-body-secondary">{{ $t('console.dashboard.usageNone') }}</p>
                <div v-if="usageRows.length" class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('console.dashboard.usage') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('console.dashboard.channel') }}</th>
                                <th scope="col" class="text-end">{{ $t('console.dashboard.sent') }}</th>
                                <th scope="col" class="text-end">{{ $t('console.dashboard.failed') }}</th>
                                <th scope="col" class="text-end">{{ $t('console.dashboard.skipped') }}</th>
                                <th scope="col" class="text-end">{{ $t('console.dashboard.cost') }}</th>
                                <th scope="col" class="text-end">{{ $t('console.dashboard.lastMonth') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in usageRows" :key="row.channel">
                                <th scope="row" class="fw-normal">{{ $t(`console.dashboard.channels.${row.channel}`) }}</th>
                                <td class="text-end">{{ formatNumber(row.now.sent) }}</td>
                                <td class="text-end">{{ formatNumber(row.now.failed) }}</td>
                                <td class="text-end">{{ formatNumber(row.now.skipped) }}</td>
                                <td class="text-end">{{ formatInr(row.now.cost) }}</td>
                                <td class="text-end text-body-secondary">{{ formatNumber(row.before.sent) }} · {{ formatInr(row.before.cost) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>
    </section>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchPlatformDashboard } from '@/api/console';
import ErrorState from '@/components/feedback/ErrorState.vue';
import StatCard from '@/components/layout/StatCard.vue';
import { formatDate, formatDateTime, formatInr, formatNumber } from '@/utils/format';
import StatusBadge from './StatusBadge.vue';

const CHANNELS = ['sms', 'whatsapp', 'voice', 'email', 'push', 'in_app'];
const EMPTY = { sent: 0, failed: 0, skipped: 0, units: 0, cost: '0.00' };

/** The console's home page figures (decision 77). Each section appears only for those who may open its page. */
export default {
    name: 'PlatformDashboard',
    components: { ErrorState, StatCard, StatusBadge },
    data() {
        return { data: null, loading: true, error: null, hidden: false };
    },
    computed: {
        liveOrganizations() {
            const counts = this.data?.organizations?.organizations;
            return counts ? counts.active + counts.grace : null;
        },
        arrHint() {
            const s = this.data.subscriptions;
            const mrr = this.$t('console.dashboard.mrr', { amount: formatInr(s.mrr, { paise: false }) });
            return s.per_student_count ? `${mrr} · ${this.$t('console.dashboard.perStudent', { count: s.per_student_count })}` : mrr;
        },
        usageRows() {
            const usage = this.data?.usage;
            if (!usage) return [];
            return CHANNELS
                .map((channel) => ({ channel, now: usage.this_month[channel] || EMPTY, before: usage.last_month[channel] || EMPTY }))
                // Channels nobody has used yet stay out of the way.
                .filter((row) => row.now.sent + row.now.failed + row.now.skipped + row.before.sent + row.before.failed + row.before.skipped > 0);
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        formatDateTime,
        formatInr,
        formatNumber,
        count(value) {
            return value === null || value === undefined ? null : formatNumber(value);
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.data = await fetchPlatformDashboard();
            } catch (error) {
                // Someone with no console page has no figures: the links below are all there is.
                if (error.response?.status === 403) this.hidden = true;
                else this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>
