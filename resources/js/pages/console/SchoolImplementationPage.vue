<template>
    <div>
        <LoadingState v-if="loading" :rows="8" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />

        <template v-else-if="tracker">
            <PageHeader :title="tracker.name" :subtitle="tracker.organization.name">
                <template #actions>
                    <StatusBadge :status="tracker.status" class="align-self-center" />
                    <router-link :to="{ name: 'console-organization', params: { id: tracker.organization.id } }" class="btn btn-outline-primary">{{ $t('console.implementation.openOrganization') }}</router-link>
                </template>
            </PageHeader>

            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3"><StatCard :label="$t('console.implementation.progress')" :value="$t('console.implementation.closedOf', { closed: tracker.progress.closed, total: tracker.progress.total })" /></div>
                <div class="col-6 col-lg-3"><StatCard :label="$t('console.implementation.blockingOpen')" :value="String(tracker.progress.blocking_open)" /></div>
                <div class="col-6 col-lg-3"><StatCard :label="$t('console.implementation.overdue')" :value="String(tracker.progress.overdue)" :tone="tracker.progress.overdue ? 'danger' : 'muted'" /></div>
                <div class="col-6 col-lg-3"><StatCard :label="$t('console.implementation.nextDue')" :value="tracker.progress.next_due_on ? formatDate(tracker.progress.next_due_on) : '—'" /></div>
            </div>

            <section v-if="tracker.checks.length" class="card mb-3" aria-labelledby="go-live-checks">
                <div class="card-body">
                    <h2 id="go-live-checks" class="h6">{{ $t('console.implementation.checksTitle') }}</h2>
                    <p class="small text-body-secondary">{{ $t('console.implementation.checksHelp') }}</p>
                    <ul class="list-unstyled mb-0">
                        <li v-for="check in tracker.checks" :key="check.key" class="d-flex align-items-center gap-2 py-1">
                            <span class="badge" :class="check.passes ? 'text-bg-success' : 'text-bg-warning'">{{ check.passes ? $t('console.implementation.checkPasses') : $t('console.implementation.checkFails') }}</span>
                            <span>{{ $t(`console.implementation.checks.${check.key}`) }}</span>
                        </li>
                    </ul>
                </div>
            </section>

            <p class="small text-body-secondary">{{ $t('console.implementation.checksLater') }}</p>

            <section v-for="section in sections" :key="section.letter" class="card mb-3" :aria-labelledby="`section-${section.letter}`">
                <div class="card-body pb-0">
                    <h2 :id="`section-${section.letter}`" class="h6 mb-0">{{ section.letter }}. {{ $t(`console.implementation.sections.${section.letter}`) }}</h2>
                </div>
                <div class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t(`console.implementation.sections.${section.letter}`) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('console.implementation.item') }}</th>
                                <th scope="col">{{ $t('console.implementation.whoDoesIt') }}</th>
                                <th scope="col">{{ $t('console.implementation.blocksGoLive') }}</th>
                                <th scope="col">{{ $t('console.columns.status') }}</th>
                                <th scope="col">{{ $t('console.implementation.responsible') }}</th>
                                <th scope="col">{{ $t('console.implementation.dueOn') }}</th>
                                <th v-if="canManage" scope="col" class="text-end">{{ $t('console.columns.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in section.items" :key="item.key">
                                <td>
                                    <span class="text-body-secondary me-1">{{ item.code }}</span>{{ $t(`console.implementation.items.${item.key}`) }}
                                    <span v-if="item.notes" class="d-block small text-body-secondary" style="white-space: pre-line">{{ item.notes }}</span>
                                </td>
                                <td class="small">{{ item.owner_side ? $t(`console.implementation.sides.${item.owner_side}`) : '—' }}</td>
                                <td class="small">{{ item.blocks ? $t(`console.implementation.blocks.${item.blocks}`) : '—' }}</td>
                                <td>
                                    <StatusBadge :status="item.status" />
                                    <span v-if="item.done_on" class="d-block small text-body-secondary">{{ formatDate(item.done_on) }}</span>
                                </td>
                                <td class="small">{{ item.owner?.name || '—' }}</td>
                                <td class="small" :class="{ 'text-danger fw-semibold': isOverdue(item) }">
                                    {{ item.due_on ? formatDate(item.due_on) : '—' }}
                                    <span v-if="isOverdue(item)" class="d-block">{{ $t('console.implementation.isOverdue') }}</span>
                                </td>
                                <td v-if="canManage" class="text-end">
                                    <button type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('console.implementation.update')}: ${item.code}`" @click="startEdit(item)">{{ $t('console.implementation.update') }}</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>

        <AppDrawer :open="form !== null" :title="form ? `${form.code} · ${$t(`console.implementation.items.${form.key}`)}` : ''" @close="form = null">
            <form v-if="form" id="implementation-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <SelectField v-model="form.status" :label="$t('console.columns.status')" :options="statusOptions" :error="errors.status" required />
                <DateField v-if="form.status === 'done'" v-model="form.doneOn" :label="$t('console.implementation.doneOn')" :max="today" :hint="$t('console.implementation.doneOnHint')" :error="errors.done_on" />
                <SelectField v-model="form.owner" :label="$t('console.implementation.responsible')" :options="staffOptions" :error="errors.owner" />
                <DateField v-model="form.dueOn" :label="$t('console.implementation.dueOn')" :error="errors.due_on" />
                <div class="mb-3">
                    <label for="implementation-notes" class="form-label">{{ $t('console.implementation.notes') }}</label>
                    <textarea id="implementation-notes" v-model="form.notes" class="form-control" :class="{ 'is-invalid': errors.notes }" rows="4" maxlength="1000" :aria-describedby="errors.notes ? 'implementation-notes-error' : null" />
                    <div v-if="errors.notes" id="implementation-notes-error" class="invalid-feedback">{{ errors.notes }}</div>
                </div>
            </form>
            <template #footer>
                <button type="submit" form="implementation-form" class="btn btn-primary" :disabled="busy">{{ $t('console.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchSchoolImplementation, updateImplementationItem } from '@/api/console';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import StatCard from '@/components/layout/StatCard.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';
import StatusBadge from './StatusBadge.vue';
import { fieldErrors } from './console';

const STATUSES = ['not_started', 'in_progress', 'waiting', 'done', 'not_needed'];

/** Today in India, as YYYY-MM-DD. */
function todayInIndia() {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
}

/** Console → one school's go-live checklist, from document 16 (decision 75). */
export default {
    name: 'SchoolImplementationPage',
    components: { AppDrawer, DateField, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, StatCard, StatusBadge },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return { tracker: null, loading: true, error: null, form: null, errors: {}, busy: false, today: todayInIndia() };
    },
    computed: {
        canManage() {
            return useSessionStore().can('platform.implementation.manage');
        },
        sections() {
            const sections = [];
            for (const item of this.tracker.items) {
                let section = sections.find((s) => s.letter === item.section);
                if (!section) {
                    section = { letter: item.section, items: [] };
                    sections.push(section);
                }
                section.items.push(item);
            }
            return sections;
        },
        statusOptions() {
            return STATUSES.map((s) => ({ value: s, label: this.$t(`console.statuses.${s}`) }));
        },
        staffOptions() {
            return [{ value: '', label: this.$t('console.implementation.nobody') }, ...this.tracker.staff.map((s) => ({ value: s.id, label: s.name }))];
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        isOverdue(item) {
            return Boolean(item.due_on) && item.due_on < this.today && !['done', 'not_needed'].includes(item.status);
        },
        /** `quiet` keeps the page on screen while it reads again after a change. */
        async load(quiet = false) {
            this.loading = !quiet;
            this.error = null;
            try {
                this.tracker = await fetchSchoolImplementation(this.id);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startEdit(item) {
            this.errors = {};
            this.form = {
                key: item.key,
                code: item.code,
                status: item.status,
                owner: item.owner?.id || '',
                dueOn: item.due_on,
                doneOn: item.done_on,
                notes: item.notes || '',
            };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { key, status, owner, dueOn, doneOn, notes } = this.form;
            try {
                await updateImplementationItem(this.id, key, {
                    status, owner: owner || null, dueOn: dueOn || null, doneOn: status === 'done' ? (doneOn || null) : null, notes: notes || null,
                });
                this.form = null;
                notifySuccess(this.$t('console.implementation.saved'));
                // Progress, overdue counts and the next due date all change: read them again.
                await this.load(true);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
