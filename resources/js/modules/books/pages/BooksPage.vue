<template>
    <div>
        <PageHeader :title="$t('accounting.books.title')" :subtitle="$t('accounting.books.intro')" />

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <EmptyState v-else-if="!entities.length" icon="bank" :title="$t('accounting.books.noEntities')" :text="$t('accounting.books.noEntitiesHelp')" />

        <section v-for="entity in entities" v-else :key="entity.id" class="card mb-3" :aria-labelledby="`books-${entity.id}`">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <div class="me-auto">
                        <h2 :id="`books-${entity.id}`" class="h5 mb-1">{{ entity.name }}</h2>
                        <span v-if="entity.basis" class="badge text-bg-light">{{ $t(`accounting.books.bases.${entity.basis}`) }}</span>
                        <span v-else class="badge text-bg-warning">{{ $t('accounting.books.basisNotChosen') }}</span>
                        <span v-if="entity.books_start_on" class="small text-body-secondary ms-2">{{ $t('accounting.books.startsOn', { date: formatDate(entity.books_start_on) }) }}</span>
                    </div>
                    <template v-if="entity.set_up">
                        <RouterLink :to="{ name: 'chart-of-accounts', params: { entity: entity.id } }" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('accounting.books.openChart')}: ${entity.name}`">{{ $t('accounting.books.openChart') }}</RouterLink>
                        <button v-if="canManage && entity.bank_accounts_missing" type="button" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="addBanks(entity)">
                            {{ $t('accounting.books.addBanks', { count: entity.bank_accounts_missing }, entity.bank_accounts_missing) }}
                        </button>
                        <button v-if="canManage" type="button" class="btn btn-outline-secondary btn-sm" :disabled="busy" :aria-label="`${$t('accounting.books.addYear')}: ${entity.name}`" @click="addYear(entity)">{{ $t('accounting.books.addYear') }}</button>
                    </template>
                    <button v-else-if="canManage" type="button" class="btn btn-primary btn-sm" :disabled="busy" :aria-label="`${$t('accounting.books.setUp')}: ${entity.name}`" @click="setUp(entity)">{{ $t('accounting.books.setUp') }}</button>
                </div>
                <p v-if="!entity.basis" class="small text-warning-emphasis mb-2">{{ $t('accounting.books.basisHelp') }}</p>
                <p v-if="!entity.set_up" class="small text-body-secondary mb-0">{{ $t('accounting.books.notSetUp') }}</p>
            </div>

            <div v-for="year in entity.years" :key="year.id" class="card-body border-top">
                <h3 class="h6 mb-2">
                    {{ $t('accounting.books.year', { name: year.name }) }}
                    <span class="small text-body-secondary fw-normal ms-2">{{ formatDate(year.starts_on) }} – {{ formatDate(year.ends_on) }} · {{ $t('accounting.books.entries', { count: year.entries }, year.entries) }}</span>
                </h3>
                <div class="table-responsive">
                    <table class="table vm-table table-sm align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('accounting.books.monthsOf', { year: year.name, name: entity.name }) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('accounting.books.month') }}</th>
                                <th scope="col">{{ $t('accounting.books.status') }}</th>
                                <th v-if="canLock" scope="col" class="text-end">{{ $t('accounting.books.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="period in year.periods" :key="period.id">
                                <td>{{ period.name }}</td>
                                <td>
                                    <span v-if="period.status === 'locked'" class="badge text-bg-secondary">{{ $t('accounting.books.locked') }}</span>
                                    <span v-else-if="period.waiting" class="badge text-bg-warning">{{ $t('accounting.books.waiting') }}</span>
                                    <span v-else class="badge text-bg-light">{{ $t('accounting.books.open') }}</span>
                                    <span v-if="period.locked_at" class="small text-body-secondary ms-2">{{ $t('accounting.books.lockedAt', { date: formatDateTime(period.locked_at) }) }}</span>
                                </td>
                                <td v-if="canLock" class="text-end">
                                    <button v-if="period.id === nextToLock(entity)" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('accounting.books.lock')}: ${period.name}`" @click="startLock(entity, period)">{{ $t('accounting.books.lock') }}</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <AppModal :open="lockForm !== null" :title="lockForm ? $t('accounting.books.lockTitle', { period: lockForm.period.name }) : ''" @close="lockForm = null">
            <form v-if="lockForm" id="lock-form" novalidate @submit.prevent="askLock">
                <p class="small">{{ $t('accounting.books.lockHelp', { entity: lockForm.entity.name }) }}</p>
                <FormErrors :errors="errors" />
                <div class="mb-0">
                    <label for="lock-reason" class="form-label">{{ $t('accounting.books.reason') }}</label>
                    <textarea id="lock-reason" v-model="lockForm.reason" class="form-control" :class="{ 'is-invalid': errors.reason }" rows="3" maxlength="300" required :aria-describedby="errors.reason ? 'lock-reason-error' : null" />
                    <div v-if="errors.reason" id="lock-reason-error" class="invalid-feedback">{{ errors.reason }}</div>
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="lockForm = null">{{ $t('common.cancel') }}</button>
                <button type="submit" form="lock-form" class="btn btn-primary" :disabled="busy">{{ $t('accounting.books.askLock') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { addBankAccountsToChart, addFiscalYear, askPeriodLock, fetchBooks, setUpBooks } from '@/api/accounting';
import { errorMessage } from '@/api/client';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { formatDate, formatDateTime } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * Accounting → Books (decision 110): each legal entity's books, set up from the chart of accounts
 * template, their April-to-March years and which months are locked. The Accountant asks to lock a
 * month once it has ended; the Principal approves.
 */
export default {
    name: 'BooksPage',
    components: { AppModal, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader },
    data() {
        return { entities: [], loading: true, error: null, busy: false, lockForm: null, errors: {} };
    },
    computed: {
        canManage() {
            return useSessionStore().can('accounting.books.manage');
        },
        canLock() {
            return useSessionStore().can('accounting.period.lock');
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        formatDateTime,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.entities = await fetchBooks();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        /** Months are locked in order: only the earliest open month, once ended and not waiting, offers it. */
        nextToLock(entity) {
            const months = entity.years.flatMap((y) => y.periods).filter((p) => p.status === 'open').sort((a, b) => a.starts_on.localeCompare(b.starts_on));
            const first = months[0];
            return first && first.ended && !first.waiting ? first.id : null;
        },
        async run(action, message) {
            this.busy = true;
            try {
                this.entities = await action();
                notifySuccess(message);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async setUp(entity) {
            const ok = await confirmAction({
                title: this.$t('accounting.books.setUpTitle', { name: entity.name }),
                message: this.$t('accounting.books.setUpMessage'),
                confirmLabel: this.$t('accounting.books.setUp'),
            });
            if (ok) await this.run(() => setUpBooks(entity.id), this.$t('accounting.books.setUpDone', { name: entity.name }));
        },
        async addYear(entity) {
            await this.run(() => addFiscalYear(entity.id), this.$t('accounting.books.yearAdded'));
        },
        async addBanks(entity) {
            await this.run(async () => {
                await addBankAccountsToChart(entity.id);
                return fetchBooks();
            }, this.$t('accounting.books.banksAdded'));
        },
        startLock(entity, period) {
            this.errors = {};
            this.lockForm = { entity, period, reason: '' };
        },
        async askLock() {
            this.busy = true;
            this.errors = {};
            try {
                this.entities = await askPeriodLock(this.lockForm.period.id, this.lockForm.reason.trim());
                notifySuccess(this.$t('accounting.books.lockAsked', { period: this.lockForm.period.name }));
                this.lockForm = null;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
