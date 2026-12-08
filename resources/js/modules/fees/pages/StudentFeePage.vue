<template>
    <div>
        <PageHeader :title="fee ? fee.student.name : $t('fees.students.one')" :subtitle="fee ? $t('fees.students.subtitle', { section: fee.section, year: fee.year.name, admissionNo: fee.student.admission_no }) : ''">
            <template #actions>
                <RouterLink :to="{ name: 'student-fees', query: fee ? { year: fee.year.id } : {} }" class="btn btn-outline-secondary">{{ $t('fees.students.back') }}</RouterLink>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="8" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <template v-else-if="fee">
            <div class="row g-3 mb-3">
                <div class="col-sm-6 col-lg-3">
                    <StatCard :label="$t('fees.students.total')" :value="formatInr(fee.total)" />
                    <p v-if="fee.concession !== '0.00'" class="small text-body-secondary mt-1 mb-0">
                        {{ $t('fees.students.gross') }}: {{ formatInr(fee.gross) }} · {{ $t('fees.students.concessionTotal') }}: {{ formatInr(fee.concession) }}
                    </p>
                </div>
                <div class="col-sm-6 col-lg-3"><StatCard :label="$t('fees.students.joined')" :value="formatDate(fee.joined_on)" /></div>
                <div class="col-sm-6 col-lg-3"><StatCard :label="$t('fees.students.admission')" :value="fee.is_new ? $t('fees.students.new') : $t('fees.students.continuing')" /></div>
                <div class="col-sm-6 col-lg-3">
                    <StatCard :label="$t('fees.students.rte')" :value="fee.is_rte ? $t('fees.students.yes') : $t('fees.students.no')" />
                </div>
            </div>
            <p v-if="fee.left_on" class="alert alert-secondary">{{ $t('fees.students.leftHelp', { date: formatDate(fee.left_on) }) }}</p>

            <div class="card mb-3">
                <div class="card-header"><h2 class="h6 mb-0">{{ $t('fees.students.plans') }}</h2></div>
                <EmptyState v-if="!fee.plans.length" :title="$t('fees.students.noPlans')" :text="$t('fees.students.noPlansHelp')" />
                <ul v-else class="list-group list-group-flush">
                    <li v-for="plan in fee.plans" :key="plan.id" class="list-group-item" :class="{ 'text-body-secondary': plan.void }">
                        <RouterLink :to="{ name: 'fee-structure', params: { id: plan.structure.id } }">{{ plan.structure.name }}</RouterLink>
                        <span class="d-block small">{{ planText(plan) }}</span>
                    </li>
                </ul>
            </div>

            <div v-if="fee.options.length" class="card mb-3">
                <div class="card-header"><h2 class="h6 mb-0">{{ $t('fees.students.options') }}</h2></div>
                <ul class="list-group list-group-flush">
                    <li v-for="option in fee.options" :key="option.head.id" class="list-group-item d-flex flex-wrap align-items-center gap-2">
                        <span class="flex-grow-1">
                            {{ option.head.name }}
                            <span class="d-block small text-body-secondary">{{ optionText(option) }}</span>
                        </span>
                        <button v-if="canManage && !fee.year.closed" type="button" class="btn btn-sm btn-outline-primary" @click="startOption(option)">
                            {{ option.taken ? $t('fees.students.changeOption') : $t('fees.students.take') }}
                        </button>
                    </li>
                </ul>
            </div>

            <div class="card mb-3">
                <div class="card-header d-flex align-items-center gap-2">
                    <h2 class="h6 mb-0 me-auto">{{ $t('fees.students.concessions') }}</h2>
                    <button v-if="canConcede && !fee.year.closed" type="button" class="btn btn-sm btn-outline-primary" @click="startConcession">{{ $t('fees.students.giveConcession') }}</button>
                </div>
                <p v-if="!fee.concessions.length" class="card-body small text-body-secondary mb-0">{{ $t('fees.students.noConcessions') }}</p>
                <ul v-else class="list-group list-group-flush">
                    <li v-for="c in fee.concessions" :key="c.id" class="list-group-item d-flex flex-wrap align-items-center gap-2">
                        <span class="flex-grow-1">
                            {{ c.type.name }}: {{ concessionText(c) }} · {{ c.head ? c.head.name : $t('fees.concessions.allHeads') }}
                            <span class="badge ms-1" :class="statusClass(c.status)">{{ $t(`fees.concessions.statuses.${c.status}`) }}</span>
                            <span class="d-block small text-body-secondary">{{ $t('fees.concessions.fromTo', { from: formatDate(c.valid_from), to: formatDate(c.valid_to) }) }} · {{ c.reason }}</span>
                            <span v-if="c.ended_on" class="d-block small text-body-secondary">{{ $t('fees.concessions.endedAfter', { date: formatDate(c.ended_on), reason: c.end_reason }) }}</span>
                        </span>
                        <button v-if="canConcede && !fee.year.closed && c.status === 'approved' && !c.ended_on" type="button" class="btn btn-sm btn-outline-secondary" :aria-label="`${$t('fees.concessions.end')}: ${c.type.name}`" @click="startEnd(c)">
                            {{ $t('fees.concessions.end') }}
                        </button>
                    </li>
                </ul>
            </div>

            <section v-if="fee.arrears.dues.length" class="card mb-3 border-danger-subtle" aria-labelledby="arrears-title">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <h2 id="arrears-title" class="h6 mb-0 me-auto">{{ $t('fees.students.arrears') }}</h2>
                    <span class="small">{{ $t('fees.students.outstanding') }}: <strong class="text-danger">{{ formatInr(fee.arrears.outstanding) }}</strong></span>
                </div>
                <div class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('fees.students.arrears') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('fees.students.arrearsYear') }}</th>
                                <th scope="col">{{ $t('fees.structures.dueOn') }}</th>
                                <th scope="col">{{ $t('fees.structures.head') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.demanded') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.takenOff') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.paid') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.outstanding') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="a in fee.arrears.dues" :key="a.id">
                                <td class="text-nowrap">{{ a.year }}</td>
                                <td class="text-nowrap">{{ formatDate(a.due_on) }}</td>
                                <td>{{ a.head }} <span class="d-block small text-body-secondary">{{ a.label }}</span></td>
                                <td class="text-end text-nowrap">{{ formatInr(a.amount) }}</td>
                                <td class="text-end text-nowrap">{{ a.adjusted === '0.00' ? '—' : formatInr(a.adjusted) }}</td>
                                <td class="text-end text-nowrap">{{ a.paid === '0.00' ? '—' : formatInr(a.paid) }}</td>
                                <td class="text-end text-nowrap fw-semibold">{{ formatInr(a.outstanding) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="card-footer small text-body-secondary mb-0">{{ $t('fees.students.arrearsHelp') }}</p>
            </section>

            <div class="card mb-3">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <h2 class="h6 mb-0 me-auto">{{ $t('fees.students.dues') }}</h2>
                    <button v-if="canCharge && !fee.year.closed" type="button" class="btn btn-sm btn-outline-primary" @click="startCharge">{{ $t('fees.students.addCharge') }}</button>
                    <span v-if="fee.demands.length" class="small">
                        {{ $t('fees.students.outstanding') }}: <strong>{{ formatInr(fee.dues.outstanding) }}</strong>
                        <template v-if="fee.dues.overdue !== '0.00'"> · <span class="text-danger">{{ $t('fees.students.overdue') }}: {{ formatInr(fee.dues.overdue) }}</span></template>
                    </span>
                    <div v-if="cancelledCount" class="form-check form-switch mb-0">
                        <input id="show-cancelled" v-model="showCancelled" class="form-check-input" type="checkbox" role="switch">
                        <label class="form-check-label small" for="show-cancelled">{{ $t('fees.students.showCancelled', { count: cancelledCount }, cancelledCount) }}</label>
                    </div>
                </div>
                <EmptyState v-if="!fee.demands.length" :title="$t('fees.students.noDues')" :text="$t('fees.students.noDuesHelp')" />
                <div v-else class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('fees.students.dues') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('fees.structures.dueOn') }}</th>
                                <th scope="col">{{ $t('fees.structures.head') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.demanded') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.takenOff') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.paid') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.outstanding') }}</th>
                                <th scope="col">{{ $t('fees.students.status') }}</th>
                                <th scope="col"><span class="visually-hidden">{{ $t('fees.students.history') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="d in shownDemands" :key="d.id" :class="{ 'text-body-secondary': d.status === 'cancelled' }">
                                <td class="text-nowrap">
                                    {{ formatDate(d.due_on) }}
                                    <span v-if="d.overdue" class="d-block small text-danger">{{ $t('fees.students.overdue') }}</span>
                                </td>
                                <td>
                                    {{ d.head.name }} <span class="d-block small text-body-secondary">{{ d.label }}</span>
                                    <span v-if="d.source === 'opening'" class="d-block small text-body-secondary">{{ $t('fees.students.openingBalance') }}</span>
                                    <span v-if="d.late_fee" class="d-block small text-danger">{{ $t('fees.students.lateFeeCharged', { amount: formatInr(d.late_fee) }) }}</span>
                                    <span v-else-if="d.late_fee_estimate" class="d-block small text-body-secondary">{{ $t('fees.students.lateFeeEstimate', { amount: formatInr(d.late_fee_estimate) }) }}</span>
                                </td>
                                <td class="text-end text-nowrap" :class="{ 'text-decoration-line-through': d.status === 'cancelled' }">{{ formatInr(d.amount) }}</td>
                                <td class="text-end text-nowrap">{{ d.adjusted === '0.00' ? '—' : formatInr(d.adjusted) }}</td>
                                <td class="text-end text-nowrap">{{ d.paid === '0.00' ? '—' : formatInr(d.paid) }}</td>
                                <td class="text-end text-nowrap fw-semibold">{{ d.status === 'cancelled' ? '—' : formatInr(d.outstanding) }}</td>
                                <td>
                                    <span class="badge" :class="demandClass(d.status)">{{ $t(`fees.students.demandStatuses.${d.status}`) }}</span>
                                    <span class="d-block small text-body-secondary">{{ booksText(d) }}</span>
                                    <span v-if="d.waiting" class="d-block small text-warning-emphasis">{{ $t(`fees.students.waiting.${d.waiting}`) }}</span>
                                </td>
                                <td class="text-end">
                                    <AppDropdown v-if="dueActions(d).length" button-class="btn btn-sm btn-outline-secondary" :aria-label="`${$t('fees.students.actions')}: ${d.head.name} ${d.label}`" end>
                                        <template #button>{{ $t('fees.students.actions') }}</template>
                                        <button v-for="action in dueActions(d)" :key="action" type="button" class="dropdown-item" @click="dueAction(action, d)">{{ $t(`fees.students.dueActions.${action}`) }}</button>
                                    </AppDropdown>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row" colspan="2">{{ $t('fees.students.total') }}</th>
                                <td class="text-end text-nowrap">{{ formatInr(fee.dues.amount) }}</td>
                                <td class="text-end text-nowrap">{{ formatInr(fee.dues.adjusted) }}</td>
                                <td class="text-end text-nowrap">{{ formatInr(fee.dues.paid) }}</td>
                                <td class="text-end text-nowrap fw-semibold">{{ formatInr(fee.dues.outstanding) }}</td>
                                <td colspan="2" />
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="card-footer small text-body-secondary mb-0">{{ $t('fees.students.duesHelp') }}</p>
            </div>

            <div class="card mb-3">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <h2 class="h6 mb-0 me-auto">{{ $t('fees.students.payments') }}</h2>
                    <span v-for="a in fee.advances" :key="a.entity" class="small">{{ $t('fees.students.advanceWith', { entity: a.entity }) }}: <strong>{{ formatInr(a.balance) }}</strong></span>
                    <span v-if="fee.deposits.total !== '0.00'" class="small">{{ $t('fees.students.depositsHeld') }}: <strong>{{ formatInr(fee.deposits.total) }}</strong></span>
                </div>
                <p v-if="!fee.payments.length" class="card-body small text-body-secondary mb-0">{{ $t('fees.students.noPayments') }}</p>
                <div v-else class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('fees.students.payments') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('fees.students.receivedOn') }}</th>
                                <th scope="col">{{ $t('fees.students.paidBy') }}</th>
                                <th scope="col">{{ $t('fees.students.settled') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in fee.payments" :key="p.id" :class="{ 'text-body-secondary': p.cancelled_on }">
                                <td class="text-nowrap">
                                    {{ formatDate(p.received_on) }}
                                    <span v-if="!p.in_books" class="d-block small text-body-secondary">{{ $t('fees.students.paymentNotInBooks') }}</span>
                                    <a v-if="p.receipt && canSeeReceipts" :href="receiptPdfUrl(p.receipt.id)" target="_blank" rel="noopener" class="d-block small font-monospace">{{ $t('fees.students.receiptNo', { number: p.receipt.number }) }}</a>
                                </td>
                                <td>
                                    {{ $t(`fees.students.paymentModes.${p.mode}`) }}<span v-if="p.reference" class="font-monospace small ms-1">{{ p.reference }}</span>
                                    <span v-if="p.family" class="d-block small text-body-secondary">{{ $t('fees.students.familyPayment', { name: p.payer }) }}</span>
                                </td>
                                <td>
                                    <span v-for="(s, i) in p.settled" :key="i" class="d-block small" :class="{ 'text-body-secondary': !s.mine }">
                                        {{ s.mine ? `${s.head} ${s.label}` : `${s.student}: ${s.head} ${s.label}` }} · {{ formatInr(s.amount) }}
                                    </span>
                                    <span v-if="p.to_advance !== '0.00'" class="d-block small">{{ $t('fees.students.toAdvance') }} · {{ formatInr(p.to_advance) }}</span>
                                </td>
                                <td class="text-end text-nowrap fw-semibold">
                                    <s v-if="p.cancelled_on">{{ formatInr(p.amount) }}</s><template v-else>{{ formatInr(p.amount) }}</template>
                                    <span v-if="p.cancelled_on" class="d-block small fw-normal">{{ $t(p.bounced ? 'fees.students.chequeBouncedOn' : 'fees.students.receiptCancelledOn', { date: formatDate(p.cancelled_on) }) }}</span>
                                    <span v-else-if="p.cheque_status === 'received' || p.cheque_status === 'deposited'" class="d-block small fw-normal text-body-secondary">{{ $t('fees.students.chequeNotCleared') }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <ul v-for="a in fee.advances" :key="a.entity" class="list-group list-group-flush border-top" :aria-label="$t('fees.students.advanceWith', { entity: a.entity })">
                    <li v-for="e in a.entries" :key="e.id" class="list-group-item d-flex gap-2 small">
                        <span class="flex-grow-1">
                            {{ formatDate(e.on) }} · {{ { credit: $t('fees.students.advanceCredit'), reversal: $t('fees.students.advanceReversal') }[e.kind] || $t('fees.students.advanceDebit', { dues: e.dues.join(', ') }) }}
                        </span>
                        <span class="text-nowrap">{{ e.kind === 'credit' ? `+ ${formatInr(e.amount)}` : `− ${formatInr(e.amount)}` }}</span>
                    </li>
                </ul>
                <p class="card-footer small text-body-secondary mb-0">{{ $t('fees.students.paymentsHelp') }}</p>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="h6 mb-0">{{ $t('fees.students.installments') }}</h2></div>
                <EmptyState v-if="!fee.lines.length" :title="$t('fees.students.noLines')" />
                <div v-else class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('fees.students.installments') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('fees.structures.dueOn') }}</th>
                                <th scope="col">{{ $t('fees.structures.head') }}</th>
                                <th scope="col">{{ $t('fees.structures.period') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.inStructure') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.charged') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.concessionCol') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.net') }}</th>
                                <th scope="col">{{ $t('fees.students.note') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="line in fee.lines" :key="`${line.plan}-${line.id}`" :class="{ 'text-body-secondary': line.charged === '0.00' }">
                                <td class="text-nowrap">{{ formatDate(line.due_on) }}</td>
                                <td>{{ line.head.name }} <span class="d-block small text-body-secondary">{{ line.label }}</span></td>
                                <td class="small text-nowrap">{{ formatDate(line.period_start) }} – {{ formatDate(line.period_end) }}</td>
                                <td class="text-end text-nowrap">{{ formatInr(line.amount) }}</td>
                                <td class="text-end text-nowrap">{{ formatInr(line.charged) }}</td>
                                <td class="text-end text-nowrap">{{ line.concession === '0.00' ? '—' : formatInr(line.concession) }}</td>
                                <td class="text-end text-nowrap fw-semibold">{{ formatInr(line.net) }}</td>
                                <td class="small">{{ lineNote(line) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row" colspan="4">{{ $t('fees.students.total') }}</th>
                                <td class="text-end text-nowrap">{{ formatInr(fee.gross) }}</td>
                                <td class="text-end text-nowrap">{{ formatInr(fee.concession) }}</td>
                                <td class="text-end text-nowrap fw-semibold">{{ formatInr(fee.total) }}</td>
                                <td />
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="card-footer small text-body-secondary mb-0">{{ $t('fees.students.chargedHelp') }}</p>
            </div>
        </template>

        <AppModal :open="history !== null" :title="history ? $t('fees.students.historyTitle', { head: history.head.name, label: history.label }) : ''" @close="history = null">
            <template v-if="history">
                <p v-if="history.status === 'cancelled'" class="alert alert-secondary small">
                    {{ $t('fees.students.cancelledBecause', { date: formatDate(history.cancelled_at), reason: history.cancel_reason }) }}
                </p>
                <template v-if="history.requests.length">
                    <h3 class="h6">{{ $t('fees.students.requestsTitle') }}</h3>
                    <ul class="list-group list-group-flush mb-3">
                        <li v-for="r in history.requests" :key="r.id" class="list-group-item px-0 d-flex gap-2">
                            <span class="flex-grow-1">
                                {{ $t(`fees.students.adjustmentKinds.${r.kind}`) }} · {{ $t(`fees.students.requestStatuses.${r.status}`) }}
                                <span class="d-block small text-body-secondary">{{ formatDate(r.created_at) }} · {{ r.reason }}</span>
                            </span>
                            <span class="text-nowrap">{{ formatInr(r.amount) }}</span>
                        </li>
                    </ul>
                </template>
                <template v-if="history.payments.length">
                    <h3 class="h6">{{ $t('fees.students.paidTitle') }}</h3>
                    <ul class="list-group list-group-flush mb-3">
                        <li v-for="p in history.payments" :key="p.id" class="list-group-item px-0 d-flex gap-2">
                            <span class="flex-grow-1">
                                {{ { advance: $t('fees.students.fromAdvance'), cancelled: $t('fees.students.paymentCancelled') }[p.from] || $t(`fees.students.paymentModes.${p.mode}`) }}<span v-if="p.reference" class="font-monospace small ms-1">{{ p.reference }}</span>
                                <span class="d-block small text-body-secondary">{{ formatDate(p.on) }}</span>
                            </span>
                            <span class="text-nowrap">{{ formatInr(p.amount) }}</span>
                        </li>
                    </ul>
                </template>
                <h3 v-if="history.requests.length || history.payments.length" class="h6">{{ $t('fees.students.adjustmentsTitle') }}</h3>
                <p v-if="!history.adjustments.length" class="small text-body-secondary mb-0">{{ $t('fees.students.noAdjustments') }}</p>
                <ul v-else class="list-group list-group-flush">
                    <li v-for="a in history.adjustments" :key="a.id" class="list-group-item px-0 d-flex gap-2">
                        <span class="flex-grow-1">
                            {{ a.concession ? `${$t(`fees.students.adjustmentKinds.${a.kind}`)}: ${a.concession}` : $t(`fees.students.adjustmentKinds.${a.kind}`) }}
                            <span class="d-block small text-body-secondary">{{ formatDate(a.created_at) }} · {{ a.reason }}</span>
                        </span>
                        <span class="text-nowrap" :class="{ 'text-body-secondary': a.kind === 'reversal' }">{{ a.kind === 'reversal' ? `+ ${formatInr(a.amount)}` : `− ${formatInr(a.amount)}` }}</span>
                    </li>
                </ul>
            </template>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="history = null">{{ $t('common.close') }}</button>
            </template>
        </AppModal>

        <AppDrawer :open="chargeForm !== null" :title="fee ? $t('fees.students.chargeTitle', { name: fee.student.name }) : ''" @close="chargeForm = null">
            <form v-if="chargeForm" id="charge-form" novalidate @submit.prevent="saveCharge">
                <FormErrors :errors="errors" />
                <p class="small text-body-secondary">{{ $t('fees.students.chargeHelp') }}</p>
                <p v-if="!fee.charge_heads.length" class="alert alert-warning small">{{ $t('fees.students.noChargeHeads') }}</p>
                <SelectField v-model="chargeForm.head" :label="$t('fees.students.chargeHead')" :options="fee.charge_heads.map((h) => ({ value: h.id, label: h.name }))" :placeholder="$t('fees.choose')" :error="errors.head" required />
                <TextField v-model="chargeForm.label" :label="$t('fees.students.chargeLabel')" :hint="$t('fees.students.chargeLabelHint')" :error="errors.label" :maxlength="60" required />
                <InrField v-model="chargeForm.amount" :label="$t('fees.students.chargeAmount')" :error="errors.amount" required />
                <DateField v-model="chargeForm.due_on" :label="$t('fees.structures.dueOn')" :min="today" :error="errors.due_on" required />
                <TextField v-model="chargeForm.reason" :label="$t('fees.students.chargeReason')" :error="errors.reason" :maxlength="300" required />
            </form>
            <template #footer>
                <button type="submit" form="charge-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.students.addCharge') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="chargeForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="waiverForm !== null" :title="waiverForm ? $t(`fees.students.waiverTitles.${waiverForm.kind}`, { due: waiverForm.name }) : ''" @close="waiverForm = null">
            <form v-if="waiverForm" id="waiver-form" novalidate @submit.prevent="saveWaiver">
                <FormErrors :errors="errors" />
                <p class="small text-body-secondary">{{ $t(`fees.students.waiverHelp.${waiverForm.kind}`, { amount: formatInr(waiverForm.max) }) }}</p>
                <InrField v-model="waiverForm.amount" :label="$t('fees.students.waiverAmount')" :error="errors.amount || errors.kind" required />
                <TextField v-model="waiverForm.reason" :label="$t('fees.students.waiverReason')" :error="errors.reason" :maxlength="300" required />
            </form>
            <template #footer>
                <button type="submit" form="waiver-form" class="btn btn-primary" :disabled="busy">{{ $t(`fees.students.dueActions.${waiverForm ? waiverForm.kind : 'waiver'}`) }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="waiverForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="cancelForm !== null" :title="cancelForm ? $t('fees.students.cancelTitle', { due: cancelForm.name }) : ''" @close="cancelForm = null">
            <form v-if="cancelForm" id="cancel-form" novalidate @submit.prevent="saveCancel">
                <FormErrors :errors="errors" />
                <p class="small text-body-secondary">{{ $t('fees.students.cancelHelp') }}</p>
                <TextField v-model="cancelForm.reason" :label="$t('fees.students.cancelReason')" :error="errors.reason || errors.demand" :maxlength="300" required />
            </form>
            <template #footer>
                <button type="submit" form="cancel-form" class="btn btn-danger" :disabled="busy">{{ $t('fees.students.dueActions.cancel') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="cancelForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="form !== null" :title="form ? $t('fees.students.optionTitle', { head: form.name }) : ''" @close="form = null">
            <form v-if="form" id="option-form" novalidate @submit.prevent="saveOption">
                <FormErrors :errors="errors" />
                <p class="small text-body-secondary">{{ $t('fees.students.optionHelp') }}</p>
                <DateField v-model="form.starts_on" :label="$t('fees.students.optionFrom')" :min="fee.year.starts_on" :max="fee.year.ends_on" :error="errors.starts_on" required />
                <DateField v-model="form.ends_on" :label="$t('fees.students.optionUntil')" :hint="$t('fees.students.optionUntilHint')" :min="fee.year.starts_on" :max="fee.year.ends_on" :error="errors.ends_on" />
            </form>
            <template #footer>
                <button type="submit" form="option-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="concessionForm !== null" :title="fee ? $t('fees.concessions.giveTitle', { name: fee.student.name }) : ''" @close="concessionForm = null">
            <form v-if="concessionForm" id="concession-form" novalidate @submit.prevent="saveConcession">
                <FormErrors :errors="errors" />
                <p class="small text-body-secondary">{{ $t('fees.concessions.giveHelp') }}</p>
                <p v-if="!fee.concession_types.length" class="alert alert-warning small">{{ $t('fees.concessions.noTypes') }}</p>
                <p v-if="!fee.concession_heads.length" class="alert alert-warning small">{{ $t('fees.concessions.noHeads') }}</p>
                <SelectField v-model="concessionForm.type" :label="$t('fees.concessions.type')" :options="typeOptions" :placeholder="$t('fees.choose')" :error="errors.type" required @update:model-value="typeChosen" />
                <SelectField v-model="concessionForm.head" :label="$t('fees.concessions.head')" :options="headOptions" :error="errors.head" />
                <SelectField v-model="concessionForm.mode" :label="$t('fees.concessions.mode')" :options="modeOptions" :error="errors.mode" required />
                <TextField v-if="concessionForm.mode === 'percent'" v-model="concessionForm.value" :label="$t('fees.concessions.valuePercent')" :error="errors.value" inputmode="decimal" required />
                <InrField v-else v-model="concessionForm.value" :label="$t('fees.concessions.valueFixed')" :error="errors.value" required />
                <DateField v-model="concessionForm.valid_from" :label="$t('fees.concessions.from')" :min="fee.year.starts_on" :max="fee.year.ends_on" :error="errors.valid_from" required />
                <DateField v-model="concessionForm.valid_to" :label="$t('fees.concessions.to')" :hint="$t('fees.concessions.toHint')" :min="fee.year.starts_on" :max="fee.year.ends_on" :error="errors.valid_to" />
                <TextField v-model="concessionForm.reason" :label="$t('fees.concessions.reason')" :error="errors.reason" :maxlength="500" required />
            </form>
            <template #footer>
                <button type="submit" form="concession-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.concessions.give') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="concessionForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="endForm !== null" :title="endForm ? $t('fees.concessions.endTitle', { name: endForm.name }) : ''" @close="endForm = null">
            <form v-if="endForm" id="end-form" novalidate @submit.prevent="saveEnd">
                <FormErrors :errors="errors" />
                <p class="small text-body-secondary">{{ $t('fees.concessions.endHelp') }}</p>
                <DateField v-model="endForm.ended_on" :label="$t('fees.concessions.lastDay')" :min="endForm.min" :max="endForm.max" :error="errors.ended_on" required />
                <TextField v-model="endForm.reason" :label="$t('fees.concessions.endReason')" :error="errors.reason" :maxlength="500" required />
            </form>
            <template #footer>
                <button type="submit" form="end-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.concessions.end') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="endForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { addCharge, askWaiver, cancelCharge, endConcession, fetchStudentFee, giveConcession, receiptPdfUrl, saveFeeOption } from '@/api/fees';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import InrField from '@/components/form/InrField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import StatCard from '@/components/layout/StatCard.vue';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate, formatInr } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';

/**
 * Fees → Students' fees → one student (decision 113): the fee structures that apply to them and
 * from when, each installment with what they are charged and why, and the optional fee heads
 * they take; their concessions (decision 114); and their dues, raised from all of it, with what
 * was taken off each and whether it is in the books (decision 116).
 */
export default {
    name: 'StudentFeePage',
    components: { AppDrawer, AppDropdown, AppModal, DateField, EmptyState, ErrorState, FormErrors, InrField, LoadingState, PageHeader, SelectField, StatCard, TextField },
    props: { id: { type: String, required: true } },
    data() {
        return { fee: null, loading: true, error: null, form: null, concessionForm: null, endForm: null, history: null, showCancelled: false, chargeForm: null, waiverForm: null, cancelForm: null, errors: {}, busy: false };
    },
    computed: {
        canSeeReceipts() {
            return useSessionStore().can(['fees.receipt.view', 'fees.payment.collect']);
        },
        canManage() {
            return useSessionStore().can('fees.plan.manage');
        },
        canCharge() {
            return useSessionStore().can('fees.charge.create');
        },
        canWaive() {
            return useSessionStore().can('fees.waiver.request');
        },
        canWriteOff() {
            return useSessionStore().can('fees.write_off.request');
        },
        today() {
            return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
        },
        canConcede() {
            return useSessionStore().can('fees.concession.request');
        },
        cancelledCount() {
            return this.fee.demands.filter((d) => d.status === 'cancelled').length;
        },
        shownDemands() {
            return this.showCancelled ? this.fee.demands : this.fee.demands.filter((d) => d.status !== 'cancelled');
        },
        typeOptions() {
            return this.fee.concession_types.map((t) => ({ value: t.id, label: t.name }));
        },
        headOptions() {
            return [{ value: '', label: this.$t('fees.concessions.allHeads') }, ...this.fee.concession_heads.map((h) => ({ value: h.id, label: h.name }))];
        },
        modeOptions() {
            return ['percent', 'fixed'].map((m) => ({ value: m, label: this.$t(`fees.concessions.modes.${m}`) }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        formatInr,
        receiptPdfUrl,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.fee = (await fetchStudentFee(this.id)).data;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        planText(plan) {
            if (plan.void) return this.$t('fees.students.planVoid');
            const from = plan.basis === 'joined' ? this.$t('fees.students.planJoined', { date: formatDate(plan.starts_on) }) : this.$t('fees.students.planMoved', { date: formatDate(plan.starts_on) });
            return plan.ends_on ? `${from} ${this.$t('fees.students.planUntil', { date: formatDate(plan.ends_on) })}` : from;
        },
        optionText(option) {
            if (!option.taken) return this.$t('fees.students.notTaken');
            const from = this.$t('fees.students.takenFrom', { date: formatDate(option.starts_on) });
            return option.ends_on ? `${from} ${this.$t('fees.students.planUntil', { date: formatDate(option.ends_on) })}` : from;
        },
        lineNote(line) {
            if (line.reason === 'pro_rata') return this.$t('fees.students.reasons.pro_rata', { charged: line.months[0], all: line.months[1] });
            if (line.reason === 'charged') return '';
            return this.$t(`fees.students.reasons.${line.reason}`);
        },
        concessionText(c) {
            return c.mode === 'percent' ? this.$t('fees.concessions.percent', { value: Number(c.value) }) : this.$t('fees.concessions.fixedEach', { amount: formatInr(c.value) });
        },
        dueActions(d) {
            const actions = [];
            if (d.adjustments.length || d.requests.length || d.payments.length || d.status === 'cancelled') actions.push('history');
            const open = d.status !== 'cancelled' && Number(d.outstanding) > 0 && !d.waiting && !this.fee.year.closed;
            if (open && this.canWaive && ['fine', 'charge'].includes(d.head_kind)) actions.push('waiver');
            if (open && this.canWriteOff) actions.push('write_off');
            if (d.by_hand && d.status !== 'cancelled' && d.paid === '0.00' && this.canCharge) actions.push('cancel');
            return actions;
        },
        dueAction(action, d) {
            this.errors = {};
            const name = `${d.head.name} ${d.label}`;
            if (action === 'history') this.history = d;
            else if (action === 'cancel') this.cancelForm = { id: d.id, name, label: d.label, reason: '' };
            else this.waiverForm = { id: d.id, kind: action, name, max: d.outstanding, amount: d.outstanding, reason: '' };
        },
        startCharge() {
            this.errors = {};
            this.chargeForm = { head: this.fee.charge_heads[0]?.id || '', label: '', amount: '', due_on: this.today, reason: '' };
        },
        async saveCharge() {
            this.busy = true;
            this.errors = {};
            try {
                this.fee = (await addCharge(this.id, this.chargeForm)).data;
                notifySuccess(this.$t('fees.students.chargeAdded', { label: this.chargeForm.label }));
                this.chargeForm = null;
            } catch (error) {
                this.showErrors(error);
            } finally {
                this.busy = false;
            }
        },
        async saveWaiver() {
            const form = this.waiverForm;
            this.busy = true;
            this.errors = {};
            try {
                const answer = await askWaiver(form.id, { kind: form.kind, amount: form.amount, reason: form.reason });
                this.fee = answer.data;
                this.waiverForm = null;
                notifySuccess(answer.waiver.status === 'approved' ? this.$t(`fees.students.waiverDone.${form.kind}`) : this.$t('fees.students.waiverWaiting'));
            } catch (error) {
                this.showErrors(error);
            } finally {
                this.busy = false;
            }
        },
        async saveCancel() {
            const form = this.cancelForm;
            this.busy = true;
            this.errors = {};
            try {
                this.fee = (await cancelCharge(form.id, form.reason)).data;
                this.cancelForm = null;
                notifySuccess(this.$t('fees.students.chargeCancelled', { label: form.label }));
            } catch (error) {
                this.showErrors(error);
            } finally {
                this.busy = false;
            }
        },
        demandClass(status) {
            return { open: 'text-bg-primary', part_paid: 'text-bg-warning', paid: 'text-bg-success', waived: 'text-bg-info', cancelled: 'text-bg-secondary' }[status];
        },
        booksText(d) {
            return d.books === 'later' ? this.$t('fees.students.books.later', { date: formatDate(d.accrual_on) }) : this.$t(`fees.students.books.${d.books}`);
        },
        statusClass(status) {
            return { waiting: 'text-bg-warning', approved: 'text-bg-success', rejected: 'text-bg-danger', withdrawn: 'text-bg-secondary' }[status];
        },
        showErrors(error) {
            const errors = error.response?.data?.errors;
            this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
        },
        startConcession() {
            this.errors = {};
            const from = this.fee.joined_on > this.fee.year.starts_on ? this.fee.joined_on : this.fee.year.starts_on;
            this.concessionForm = { type: '', head: '', mode: 'percent', value: '', valid_from: from, valid_to: null, reason: '' };
        },
        typeChosen(id) {
            const type = this.fee.concession_types.find((t) => t.id === id);
            if (type?.default_mode) {
                this.concessionForm.mode = type.default_mode;
                this.concessionForm.value = type.default_mode === 'percent' ? String(Number(type.default_value)) : type.default_value;
            }
        },
        async saveConcession() {
            const form = this.concessionForm;
            this.busy = true;
            this.errors = {};
            try {
                const answer = await giveConcession(this.id, { ...form, head: form.head || null, valid_to: form.valid_to || null });
                this.fee = answer.data;
                this.concessionForm = null;
                notifySuccess(answer.concession.status === 'approved' ? this.$t('fees.concessions.given') : this.$t('fees.concessions.waiting'));
            } catch (error) {
                this.showErrors(error);
            } finally {
                this.busy = false;
            }
        },
        startEnd(c) {
            this.errors = {};
            const before = new Date(`${c.valid_from}T00:00:00Z`);
            before.setUTCDate(before.getUTCDate() - 1);
            const last = new Date(`${c.valid_to}T00:00:00Z`);
            last.setUTCDate(last.getUTCDate() - 1);
            this.endForm = { id: c.id, name: c.type.name, ended_on: null, reason: '', min: before.toISOString().slice(0, 10), max: last.toISOString().slice(0, 10) };
        },
        async saveEnd() {
            const form = this.endForm;
            this.busy = true;
            this.errors = {};
            try {
                this.fee = (await endConcession(form.id, { ended_on: form.ended_on, reason: form.reason })).data;
                this.endForm = null;
                notifySuccess(this.$t('fees.concessions.ended', { name: form.name }));
            } catch (error) {
                this.showErrors(error);
            } finally {
                this.busy = false;
            }
        },
        startOption(option) {
            this.errors = {};
            this.form = { head: option.head.id, name: option.head.name, starts_on: option.starts_on || this.fee.joined_on, ends_on: option.ends_on };
        },
        async saveOption() {
            this.busy = true;
            this.errors = {};
            try {
                this.fee = (await saveFeeOption(this.id, { head: this.form.head, starts_on: this.form.starts_on, ends_on: this.form.ends_on || null })).data;
                notifySuccess(this.$t('fees.students.optionSaved', { head: this.form.name }));
                this.form = null;
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
