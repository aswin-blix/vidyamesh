<template>
    <div>
        <PageHeader :title="$t('approvals.title')" :subtitle="$t('approvals.intro')" />

        <AppTabs v-model="box" :tabs="tabs">
            <template #[box]>
                <DataTable
                    :columns="columns"
                    :rows="requests"
                    :total="total"
                    :page="page"
                    :per-page="perPage"
                    :loading="loading"
                    :error="error"
                    :caption="tabs.find((t) => t.key === box).label"
                    :storage-key="`approvals.${box}`"
                    @update:page="(p) => { page = p; load(); }"
                    @retry="load"
                >
                    <template #cell-requested_at="{ value }">
                        <span class="text-nowrap">{{ formatDateTime(value) }}</span>
                    </template>
                    <template #cell-title="{ row }">
                        <small class="text-body-secondary d-block">{{ row.workflow.label }}</small>
                        {{ row.title }}
                    </template>
                    <template #cell-amount="{ value }">
                        <span class="text-nowrap">{{ value === null ? '—' : formatInr(value) }}</span>
                    </template>
                    <template #cell-requested_by="{ row }">{{ row.requested_by.name }}</template>
                    <template #cell-status="{ row }">
                        <span class="badge" :class="statusClass(row.status)">{{ $t(`approvals.status.${row.status}`) }}</span>
                        <small v-if="row.waiting_on" class="d-block text-body-secondary">{{ waitingText(row.waiting_on) }}</small>
                    </template>
                    <template #cell-open="{ row }">
                        <button type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${row.can_act ? $t('approvals.decide') : $t('approvals.view')}: ${row.title}`" @click="openRequest(row)">
                            {{ row.can_act ? $t('approvals.decide') : $t('approvals.view') }}
                        </button>
                    </template>
                    <template #empty>
                        <EmptyState icon="inbox" :title="$t(`approvals.empty.${box}`)" />
                    </template>
                </DataTable>
            </template>
        </AppTabs>

        <section class="card mt-4" aria-labelledby="delegation-title">
            <div class="card-body">
                <h2 id="delegation-title" class="h6">{{ $t('approvals.delegation.title') }}</h2>
                <p class="small text-body-secondary">{{ $t('approvals.delegation.intro') }}</p>

                <ul v-if="delegations.length" class="list-group mb-3">
                    <li v-for="d in delegations" :key="d.id" class="list-group-item d-flex justify-content-between align-items-center gap-2">
                        <span>
                            {{ d.given ? $t('approvals.delegation.given', { name: d.delegate }) : $t('approvals.delegation.received', { name: d.delegator }) }}
                            <small class="d-block text-body-secondary">
                                {{ formatDate(d.starts_on) }} – {{ formatDate(d.ends_on) }}<template v-if="d.reason"> · {{ d.reason }}</template>
                            </small>
                        </span>
                        <button v-if="d.given" type="button" class="btn btn-outline-danger btn-sm" :aria-label="$t('approvals.delegation.removeNamed', { name: d.delegate })" @click="removeDelegation(d)">
                            {{ $t('approvals.delegation.remove') }}
                        </button>
                    </li>
                </ul>

                <form class="row g-2 align-items-start" novalidate @submit.prevent="addDelegation">
                    <div class="col-12 col-lg-6">
                        <SelectField v-model="form.delegate" :label="$t('approvals.delegation.person')" :options="candidateOptions" :placeholder="$t('approvals.delegation.choose')" :error="formErrors.delegate" required />
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <DateField v-model="form.startsOn" :label="$t('approvals.delegation.from')" :min="today" :error="formErrors.starts_on" required />
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <DateField v-model="form.endsOn" :label="$t('approvals.delegation.to')" :min="form.startsOn || today" :error="formErrors.ends_on" required />
                    </div>
                    <div class="col-12 col-lg-9">
                        <TextField v-model="form.reason" :label="$t('approvals.delegation.reason')" :maxlength="200" :error="formErrors.reason" />
                    </div>
                    <div class="col-12 col-lg-3 pt-lg-4">
                        <button type="submit" class="btn btn-primary w-100 mt-lg-2" :disabled="saving">{{ $t('approvals.delegation.add') }}</button>
                    </div>
                </form>
            </div>
        </section>

        <AppDrawer :open="open !== null" :title="open ? open.workflow.label : ''" @close="open = null">
            <template v-if="open">
                <p class="fw-semibold">{{ open.title }}</p>
                <dl class="row small">
                    <template v-if="open.amount !== null">
                        <dt class="col-5">{{ $t('approvals.columns.amount') }}</dt>
                        <dd class="col-7">{{ formatInr(open.amount) }}</dd>
                    </template>
                    <dt class="col-5">{{ $t('approvals.columns.requestedBy') }}</dt>
                    <dd class="col-7">{{ open.requested_by.name }}, {{ formatDateTime(open.requested_at) }}</dd>
                    <dt class="col-5">{{ $t('approvals.columns.status') }}</dt>
                    <dd class="col-7">
                        {{ $t(`approvals.status.${open.status}`) }}
                        <span v-if="open.waiting_on" class="d-block text-body-secondary">{{ waitingText(open.waiting_on) }}</span>
                    </dd>
                </dl>

                <table v-if="payloadRows.length" class="table table-sm">
                    <caption class="caption-top fw-semibold text-body">{{ $t('approvals.whatHappens') }}</caption>
                    <tbody>
                        <tr v-for="row in payloadRows" :key="row.key">
                            <th scope="row" class="fw-normal">{{ row.label }}</th>
                            <td>{{ row.value }}</td>
                        </tr>
                    </tbody>
                </table>

                <h3 class="h6 mt-3">{{ $t('approvals.history') }}</h3>
                <ol class="list-unstyled small">
                    <li v-for="(action, index) in open.actions" :key="index" class="mb-2">
                        <strong>{{ $t(`approvals.decisions.${action.decision}`) }}</strong>
                        <template v-if="action.by"> · {{ action.by }}</template>
                        <template v-if="action.on_behalf_of"> ({{ $t('approvals.onBehalfOf', { name: action.on_behalf_of }) }})</template>
                        <span class="d-block text-body-secondary">{{ formatDateTime(action.at) }}</span>
                        <span v-if="action.comment" class="d-block">“{{ action.comment }}”</span>
                    </li>
                    <li v-if="!open.actions.length" class="text-body-secondary">{{ $t('approvals.noDecisionsYet') }}</li>
                </ol>

                <form v-if="open.can_act" novalidate @submit.prevent>
                    <label for="approval-comment" class="form-label">{{ $t('approvals.comment') }}</label>
                    <textarea id="approval-comment" v-model="comment" class="form-control" :class="{ 'is-invalid': decisionError }" rows="3" maxlength="1000" :aria-describedby="decisionError ? 'approval-comment-error' : undefined" />
                    <div v-if="decisionError" id="approval-comment-error" class="invalid-feedback">{{ decisionError }}</div>
                    <div class="d-flex gap-2 mt-3">
                        <button type="button" class="btn btn-success" :disabled="saving" @click="decide('approve')">{{ $t('approvals.approve') }}</button>
                        <button type="button" class="btn btn-outline-danger" :disabled="saving" @click="decide('reject')">{{ $t('approvals.reject') }}</button>
                    </div>
                </form>
                <button v-if="open.can_cancel" type="button" class="btn btn-outline-secondary mt-3" :disabled="saving" @click="withdraw">{{ $t('approvals.withdraw') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import {
    createDelegation, decideApproval, deleteDelegation, fetchApproval, fetchApprovals, fetchDelegateCandidates, fetchDelegations,
} from '@/api/approvals';
import { errorMessage } from '@/api/client';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import DateField from '@/components/form/DateField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppTabs from '@/components/layout/AppTabs.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { confirmAction } from '@/utils/confirm';
import { formatDate, formatDateTime, formatInr, todayIso } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

const STATUS_CLASSES = {
    pending: 'text-bg-warning',
    approved: 'text-bg-success',
    rejected: 'text-bg-danger',
    cancelled: 'text-bg-secondary',
    expired: 'text-bg-secondary',
};

const BOXES = ['waiting', 'mine', 'decided'];

const emptyForm = () => ({ delegate: '', startsOn: todayIso(), endsOn: null, reason: '' });

/** "My Approvals": what waits for me, what I asked for, and what I decided, across every module. */
export default {
    name: 'ApprovalsPage',
    components: { AppDrawer, AppTabs, DataTable, DateField, EmptyState, PageHeader, SelectField, TextField },
    data() {
        return {
            box: BOXES.includes(this.$route.query.box) ? this.$route.query.box : 'waiting',
            requests: [],
            total: 0,
            page: 1,
            perPage: 25,
            loading: true,
            error: null,
            open: null,
            comment: '',
            decisionError: null,
            saving: false,
            delegations: [],
            candidates: [],
            form: emptyForm(),
            formErrors: {},
            today: todayIso(),
        };
    },
    computed: {
        tabs() {
            return [
                { key: 'waiting', label: this.$t('approvals.boxes.waiting') },
                { key: 'mine', label: this.$t('approvals.boxes.mine') },
                { key: 'decided', label: this.$t('approvals.boxes.decided') },
            ];
        },
        columns() {
            return [
                { key: 'requested_at', label: this.$t('approvals.columns.when'), required: true },
                { key: 'title', label: this.$t('approvals.columns.request'), required: true },
                { key: 'amount', label: this.$t('approvals.columns.amount'), align: 'end' },
                ...(this.box === 'mine' ? [] : [{ key: 'requested_by', label: this.$t('approvals.columns.requestedBy') }]),
                { key: 'status', label: this.$t('approvals.columns.status') },
                { key: 'open', label: this.$t('approvals.columns.open'), align: 'end', required: true },
            ];
        },
        candidateOptions() {
            return this.candidates.map((c) => ({ value: c.id, label: c.name }));
        },
        payloadRows() {
            return Object.entries(this.open?.payload || {}).map(([key, value]) => {
                const labelKey = `approvals.payload.${key}`;
                const isAmount = (key === 'amount' || key.endsWith('_amount')) && /^\d+(\.\d{1,2})?$/.test(String(value));
                return { key, label: this.$te(labelKey) ? this.$t(labelKey) : key, value: isAmount ? formatInr(String(value)) : this.show(value) };
            });
        },
    },
    watch: {
        // The bell links to a box; following it while already here changes the box.
        '$route.query.box'(box) {
            if (BOXES.includes(box)) this.box = box;
        },
        box() {
            this.page = 1;
            this.load();
        },
    },
    created() {
        this.load();
        this.loadDelegations();
    },
    methods: {
        formatDate,
        formatDateTime,
        formatInr,

        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchApprovals({ box: this.box, page: this.page, perPage: this.perPage });
                this.requests = result.data;
                this.total = result.meta.total;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },

        async loadDelegations() {
            try {
                [this.delegations, this.candidates] = await Promise.all([fetchDelegations(), fetchDelegateCandidates()]);
            } catch {
                // The inbox works without this section; the API client has already shown any server error.
            }
        },

        async openRequest(row) {
            this.comment = '';
            this.decisionError = null;
            try {
                this.open = await fetchApproval(row.id);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            }
        },

        async decide(decision) {
            this.decisionError = null;
            if (decision === 'reject' && !this.comment.trim()) {
                this.decisionError = this.$t('approvals.reasonNeeded');
                return;
            }
            this.saving = true;
            try {
                const result = await decideApproval(this.open.id, decision, this.comment.trim() || null);
                if (decision === 'approve' && result.status === 'pending') {
                    notifySuccess(this.$t('approvals.passedOn', { who: result.waiting_on.person || result.waiting_on.role }));
                } else {
                    notifySuccess(this.$t(decision === 'approve' ? 'approvals.approved' : 'approvals.rejected', { title: result.title }));
                }
                this.open = null;
            } catch (error) {
                if (error?.response?.status === 409) {
                    notifyError(error.response.data.message);
                    this.open = null;
                } else {
                    this.decisionError = errorMessage(error) || this.$t('errors.generic');
                }
            } finally {
                this.saving = false;
                this.load();
            }
        },

        async withdraw() {
            const ok = await confirmAction({
                title: this.$t('approvals.withdrawTitle'),
                message: this.$t('approvals.withdrawMessage', { title: this.open.title }),
                confirmLabel: this.$t('approvals.withdraw'),
                danger: true,
            });
            if (!ok) return;

            this.saving = true;
            try {
                await decideApproval(this.open.id, 'cancel');
                notifySuccess(this.$t('approvals.withdrawn'));
                this.open = null;
                this.load();
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.saving = false;
            }
        },

        async addDelegation() {
            this.formErrors = {};
            this.saving = true;
            try {
                const saved = await createDelegation(this.form);
                notifySuccess(this.$t('approvals.delegation.saved', { name: saved.delegate }));
                this.form = emptyForm();
                this.loadDelegations();
            } catch (error) {
                const errors = error?.response?.data?.errors;
                if (errors) {
                    this.formErrors = Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
                } else {
                    notifyError(errorMessage(error) || this.$t('errors.generic'));
                }
            } finally {
                this.saving = false;
            }
        },

        async removeDelegation(delegation) {
            const ok = await confirmAction({
                title: this.$t('approvals.delegation.removeTitle'),
                message: this.$t('approvals.delegation.removeMessage', { name: delegation.delegate }),
                confirmLabel: this.$t('approvals.delegation.remove'),
                danger: true,
            });
            if (!ok) return;

            try {
                await deleteDelegation(delegation.id);
                this.loadDelegations();
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            }
        },

        statusClass(status) {
            return STATUS_CLASSES[status] || 'text-bg-secondary';
        },

        waitingText(waiting) {
            const who = waiting.person || waiting.role || '—';
            const step = this.$t('approvals.stepOf', { step: waiting.step, steps: waiting.steps });
            return waiting.escalated_to
                ? this.$t('approvals.waitingEscalated', { who, escalated: waiting.escalated_to, step })
                : this.$t('approvals.waitingFor', { who, step });
        },

        show(value) {
            if (value === null || value === undefined || value === '') return '—';
            if (typeof value === 'boolean') return value ? this.$t('audit.yes') : this.$t('audit.no');
            if (typeof value === 'object') return JSON.stringify(value);
            return String(value);
        },
    },
};
</script>
