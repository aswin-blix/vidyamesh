<template>
    <div>
        <PageHeader :title="$t('fees.counter.title')" :subtitle="$t('fees.counter.intro')">
            <template #actions>
                <RouterLink :to="{ name: 'fee-receipts' }" class="btn btn-outline-primary">{{ $t('fees.counter.receiptsLink') }}</RouterLink>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="4" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />

        <div v-else-if="!session" class="card col-md-8 col-lg-5">
            <form class="card-body" novalidate @submit.prevent="open">
                <h2 class="h6">{{ $t('fees.counter.openTitle') }}</h2>
                <p class="small text-body-secondary">{{ $t('fees.counter.openHelp') }}</p>
                <FormErrors :errors="errors" />
                <InrField v-model="openingCash" :label="$t('fees.counter.openingCash')" :error="errors.opening_cash" required />
                <button type="submit" class="btn btn-primary" :disabled="busy">{{ $t('fees.counter.open') }}</button>
            </form>
        </div>

        <template v-else>
            <section class="card mb-3" :aria-label="$t('fees.counter.sessionTitle')">
                <div class="card-body d-flex flex-wrap gap-4 py-2 small">
                    <span>{{ $t('fees.counter.openSince', { time: formatDateTime(session.opened_at) }) }}</span>
                    <span>{{ $t('fees.counter.openingCash') }}: <strong>{{ formatInr(session.opening_cash) }}</strong></span>
                    <span>{{ $t('fees.counter.collected') }}: <strong data-test="collected">{{ formatInr(session.collected) }}</strong></span>
                    <span>{{ $t('fees.counter.receiptsCount', { count: session.receipts }, session.receipts) }}</span>
                    <span v-for="(amount, mode) in session.by_mode" :key="mode" class="text-body-secondary">{{ $t(`fees.students.paymentModes.${mode}`) }} {{ formatInr(amount) }}</span>
                    <button type="button" class="btn btn-outline-danger btn-sm ms-auto" @click="closing = true">{{ $t('fees.closing.closeButton') }}</button>
                </div>
            </section>
            <CloseCounterModal :open="closing" :session="session" @close="closing = false" @closed="closed" />

            <div v-if="receipt" class="alert alert-success d-flex flex-wrap align-items-center gap-2" role="status">
                <span class="me-auto">{{ $t('fees.counter.issued', { number: receipt.receipt_no, amount: formatInr(receipt.amount) }) }}</span>
                <a :href="receiptPdfUrl(receipt.id)" target="_blank" rel="noopener" class="btn btn-success btn-sm">{{ $t('fees.counter.openReceipt') }}</a>
                <button type="button" class="btn btn-outline-success btn-sm" @click="nextStudent">{{ $t('fees.counter.next') }}</button>
            </div>

            <div class="row g-3">
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-body">
                            <TextField v-model="query" type="search" :label="$t('fees.counter.find')" :hint="$t('fees.counter.findHint')" autocomplete="off" @update:model-value="search" />
                            <p v-if="query.trim().length >= 2 && !finding && !found.length" class="small text-body-secondary mb-0">{{ $t('fees.counter.noneFound') }}</p>
                        </div>
                        <div v-if="found.length" class="list-group list-group-flush">
                            <button v-for="s in found" :key="s.id" type="button" class="list-group-item list-group-item-action" :class="{ active: family && family.children[0].id === s.id }" @click="choose(s.id)">
                                {{ s.name }}
                                <span class="d-block small" :class="family && family.children[0].id === s.id ? '' : 'text-body-secondary'">{{ s.admission_no }} · {{ s.class }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <LoadingState v-if="loadingFamily" :rows="4" />
                    <EmptyState v-else-if="!family" icon="search" :title="$t('fees.counter.pickTitle')" :text="$t('fees.counter.pickHelp')" />
                    <template v-else>
                        <div class="card mb-3">
                            <ul class="list-group list-group-flush">
                                <li v-for="c in family.children" :key="c.id" class="list-group-item d-flex flex-wrap gap-2">
                                    <span class="me-auto">
                                        <RouterLink v-if="c.enrollment && canSeeFees" :to="{ name: 'student-fee', params: { id: c.enrollment } }">{{ c.name }}</RouterLink>
                                        <template v-else>{{ c.name }}</template>
                                        <span class="small text-body-secondary ms-2">{{ c.admission_no }}<template v-if="c.class"> · {{ c.class }}</template></span>
                                    </span>
                                </li>
                            </ul>
                        </div>

                        <EmptyState v-if="!family.entities.length" icon="check" :title="$t('fees.counter.nothingDue')" />

                        <form v-for="e in family.entities" :key="e.id" class="card mb-3" novalidate @submit.prevent="collect(e)">
                            <div class="card-header d-flex flex-wrap align-items-center gap-3">
                                <h2 class="h6 mb-0 me-auto">{{ e.name }}</h2>
                                <span class="small">{{ $t('fees.counter.dueNow') }}: <strong>{{ formatInr(e.due_now) }}</strong></span>
                                <span class="small text-body-secondary">{{ $t('fees.counter.outstanding') }}: {{ formatInr(e.outstanding) }}</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table vm-table table-sm align-middle mb-0">
                                    <caption class="visually-hidden">{{ $t('fees.counter.dues', { entity: e.name }) }}</caption>
                                    <thead>
                                        <tr>
                                            <th v-if="family.children.length > 1" scope="col">{{ $t('fees.counter.student') }}</th>
                                            <th scope="col">{{ $t('fees.counter.due') }}</th>
                                            <th scope="col">{{ $t('fees.counter.dueOn') }}</th>
                                            <th scope="col" class="text-end">{{ $t('fees.counter.toPay') }}</th>
                                            <th v-if="forms[e.id].choose" scope="col" class="text-end">{{ $t('fees.counter.payNow') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="d in e.dues" :key="d.id" :class="{ 'text-body-secondary': !d.fallen_due }">
                                            <td v-if="family.children.length > 1">{{ childName(d.student) }}</td>
                                            <td>{{ d.head }} {{ d.label }}<span v-if="d.year !== currentYear" class="badge text-bg-warning ms-1">{{ d.year }}</span></td>
                                            <td class="text-nowrap">{{ formatDate(d.due_on) }}<span v-if="!d.fallen_due" class="d-block small">{{ $t('fees.counter.notYetDue') }}</span></td>
                                            <td class="text-end text-nowrap">{{ formatInr(d.outstanding) }}</td>
                                            <td v-if="forms[e.id].choose" class="text-end">
                                                <input v-model="forms[e.id].allocate[d.id]" class="form-control form-control-sm text-end" inputmode="decimal" :aria-label="$t('fees.counter.payOn', { due: `${d.head} ${d.label}` })">
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="card-body border-top">
                                <p v-for="a in e.advances" :key="a.student" class="small mb-2">{{ $t('fees.counter.advance', { name: childName(a.student), amount: formatInr(a.balance) }) }}</p>
                                <FormErrors :errors="forms[e.id].errors" />
                                <div class="row g-2">
                                    <div v-if="family.children.length > 1" class="col-12">
                                        <fieldset>
                                            <legend class="form-label fs-6">{{ $t('fees.counter.forStudents') }}</legend>
                                            <div v-for="c in family.children" :key="c.id" class="form-check form-check-inline">
                                                <input :id="`for-${e.id}-${c.id}`" v-model="forms[e.id].students" class="form-check-input" type="checkbox" :value="c.id">
                                                <label class="form-check-label" :for="`for-${e.id}-${c.id}`">{{ c.name }}</label>
                                            </div>
                                        </fieldset>
                                    </div>
                                    <div class="col-sm-6">
                                        <InrField v-model="forms[e.id].amount" :label="$t('fees.counter.amount')" :error="forms[e.id].errors.amount" required />
                                    </div>
                                    <div class="col-sm-6">
                                        <SelectField v-model="forms[e.id].mode" :label="$t('fees.counter.mode')" :options="modeOptions" :error="forms[e.id].errors.mode" required />
                                    </div>
                                    <template v-if="forms[e.id].mode !== 'cash'">
                                        <div class="col-sm-6">
                                            <TextField v-model="forms[e.id].reference" :label="$t('fees.counter.reference')" :error="forms[e.id].errors.reference" :maxlength="40" />
                                        </div>
                                        <template v-if="isCheque(forms[e.id].mode)">
                                            <div class="col-sm-6">
                                                <TextField v-model="forms[e.id].cheque_bank" :label="$t('fees.counter.chequeBank')" :error="forms[e.id].errors.cheque_bank" :maxlength="100" required />
                                            </div>
                                            <div class="col-sm-6">
                                                <DateField v-model="forms[e.id].cheque_date" :label="$t('fees.counter.chequeDate')" :hint="$t('fees.counter.chequeDateHint')" :error="forms[e.id].errors.cheque_date" required />
                                            </div>
                                        </template>
                                        <div v-else class="col-sm-6">
                                            <SelectField v-model="forms[e.id].bank_account" :label="$t('fees.counter.bank')" :options="e.bank_accounts.map((b) => ({ value: b.id, label: b.label }))" :placeholder="$t('fees.counter.bankNone')" :hint="$t('fees.counter.bankHint')" :error="forms[e.id].errors.bank_account" />
                                        </div>
                                    </template>
                                    <div v-if="family.payers.length" class="col-sm-6">
                                        <SelectField v-model="forms[e.id].payer" :label="$t('fees.counter.payer')" :options="family.payers.map((p) => ({ value: p.id, label: p.name }))" :placeholder="$t('fees.counter.payerNone')" :error="forms[e.id].errors.payer" />
                                    </div>
                                    <div class="col-sm-6">
                                        <SelectField v-model="forms[e.id].language" :label="$t('fees.counter.language')" :options="languageOptions" />
                                    </div>
                                    <div class="col-12">
                                        <TextField v-model="forms[e.id].remarks" :label="$t('fees.counter.remarks')" :error="forms[e.id].errors.remarks" :maxlength="200" />
                                    </div>
                                </div>
                                <div v-if="canChoose" class="form-check mb-3">
                                    <input :id="`choose-${e.id}`" v-model="forms[e.id].choose" class="form-check-input" type="checkbox">
                                    <label class="form-check-label" :for="`choose-${e.id}`">{{ $t('fees.counter.chooseDues') }}</label>
                                </div>
                                <button type="submit" class="btn btn-primary" :disabled="busy || !forms[e.id].students.length">
                                    {{ $t('fees.counter.collect', { amount: formatInr(forms[e.id].amount || '0') }) }}
                                </button>
                            </div>
                        </form>
                    </template>
                </div>
            </div>
        </template>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { collectPayment, fetchCounter, fetchCounterFamily, findCounterStudents, openCounter, receiptPdfUrl } from '@/api/fees';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import InrField from '@/components/form/InrField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import CloseCounterModal from '../components/CloseCounterModal.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate, formatDateTime, formatInr, todayIso } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

const MODES = ['cash', 'upi_qr', 'cheque', 'dd', 'neft', 'pos', 'challan'];
const LANGUAGES = ['en', 'ta', 'hi'];

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field.split('.')[0], messages[0]]));
    return { _: errorMessage(error) || fallback };
}

function newKey() {
    return crypto.randomUUID();
}

/**
 * Fees → Collect fees (decision 120): the person opens their counter session, finds a student,
 * sees what the family owes to each entity, and takes a payment; the receipt is issued with it.
 * Each form carries a key made when it was opened, so a double click or a retry after a lost
 * answer gives the same receipt, never a second payment.
 */
export default {
    name: 'CounterPage',
    components: { CloseCounterModal, DateField, EmptyState, ErrorState, FormErrors, InrField, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return {
            session: null, canChoose: false, loading: true, error: null, busy: false, errors: {}, openingCash: null, closing: false,
            query: '', found: [], finding: false, family: null, loadingFamily: false, forms: {}, receipt: null, timer: null,
        };
    },
    computed: {
        canSeeFees() {
            return useSessionStore().can('fees.plan.view');
        },
        modeOptions() {
            return MODES.map((m) => ({ value: m, label: this.$t(`fees.students.paymentModes.${m}`) }));
        },
        languageOptions() {
            return LANGUAGES.map((l) => ({ value: l, label: this.$t(`fees.counter.languages.${l}`) }));
        },
        currentYear() {
            const years = (this.family?.entities || []).flatMap((e) => e.dues.map((d) => d.year)).sort();
            return years[years.length - 1];
        },
    },
    created() {
        this.load();
    },
    beforeUnmount() {
        clearTimeout(this.timer);
    },
    methods: {
        formatDate,
        formatDateTime,
        formatInr,
        receiptPdfUrl,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const { data } = await fetchCounter();
                this.session = data.session;
                this.canChoose = data.can_choose_dues;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        async open() {
            this.busy = true;
            this.errors = {};
            try {
                this.session = (await openCounter(this.openingCash)).data.session;
                notifySuccess(this.$t('fees.counter.opened'));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        /** The counter is closed for the day (decision 123): a new session starts with the next opening. */
        closed(session) {
            this.closing = false;
            this.nextStudent();
            this.session = null;
            this.openingCash = null;
            notifySuccess(this.$t(session.difference === '0.00' ? 'fees.closing.closed' : 'fees.closing.closedDifference', { counted: formatInr(session.counted_cash), difference: formatInr(session.difference) }));
        },
        search() {
            clearTimeout(this.timer);
            this.timer = setTimeout(async () => {
                const text = this.query.trim();
                if (text.length < 2) {
                    this.found = [];
                    return;
                }
                this.finding = true;
                try {
                    this.found = (await findCounterStudents(text)).data;
                } catch (error) {
                    notifyError(errorMessage(error) || this.$t('errors.generic'));
                } finally {
                    this.finding = false;
                }
            }, 250);
        },
        async choose(student) {
            this.loadingFamily = true;
            try {
                this.showFamily((await fetchCounterFamily(student)).data);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.loadingFamily = false;
            }
        },
        showFamily(family) {
            const language = LANGUAGES.includes(this.$i18n.locale) ? this.$i18n.locale : 'en';
            this.forms = Object.fromEntries(family.entities.map((e) => [e.id, {
                students: [...new Set(e.dues.map((d) => d.student).filter(Boolean))],
                amount: e.due_now === '0.00' ? null : e.due_now,
                mode: 'cash', reference: '', bank_account: '', cheque_bank: '', cheque_date: todayIso(), payer: family.payers.length === 1 ? family.payers[0].id : '',
                remarks: '', language, choose: false, allocate: {}, errors: {}, key: newKey(),
            }]));
            this.family = family;
        },
        isCheque(mode) {
            return mode === 'cheque' || mode === 'dd';
        },
        childName(id) {
            return this.family.children.find((c) => c.id === id)?.name || '';
        },
        async collect(entity) {
            const form = this.forms[entity.id];
            form.errors = {};
            const allocate = form.choose
                ? Object.entries(form.allocate).filter(([, amount]) => String(amount || '').trim() !== '').map(([due, amount]) => ({ due, amount: String(amount).trim() }))
                : null;
            this.busy = true;
            try {
                const { data } = await collectPayment({
                    students: form.students, entity: entity.id, amount: form.amount, mode: form.mode,
                    bank_account: form.mode === 'cash' || this.isCheque(form.mode) ? null : form.bank_account || null,
                    reference: form.mode === 'cash' ? null : form.reference || null,
                    cheque_bank: this.isCheque(form.mode) ? form.cheque_bank || null : null,
                    cheque_date: this.isCheque(form.mode) ? form.cheque_date || null : null,
                    payer: form.payer || null, remarks: form.remarks || null, allocate: allocate && allocate.length ? allocate : null,
                    key: form.key, language: form.language,
                });
                this.receipt = data;
                const [counter, family] = await Promise.all([fetchCounter(), fetchCounterFamily(this.family.children[0].id)]);
                this.session = counter.data.session;
                this.showFamily(family.data);
            } catch (error) {
                form.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        nextStudent() {
            this.receipt = null;
            this.family = null;
            this.found = [];
            this.query = '';
        },
    },
};
</script>
