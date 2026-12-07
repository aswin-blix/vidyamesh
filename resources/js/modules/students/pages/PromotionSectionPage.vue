<template>
    <div>
        <LoadingState v-if="!page && !error" :rows="8" />
        <ErrorState v-else-if="!page" :message="error" @retry="load" />
        <template v-else>
            <PageHeader
                :title="$t('promotion.sectionTitle', { section: page.section.label })"
                :subtitle="page.next_year ? $t('promotion.sectionSubtitle', { year: page.year.name, next: page.next_year.name }) : page.year.name"
            />

            <div v-if="!page.next_year" class="alert alert-warning">
                {{ $t('promotion.noNextYear', { year: page.year.name }) }}
                <router-link :to="{ name: 'promotion' }">{{ $t('promotion.backToRollover') }}</router-link>
            </div>
            <template v-else>
                <p class="small text-body-secondary">
                    {{ page.next_class ? $t('promotion.goesTo', { class: page.section.class, next: page.next_class }) : $t('promotion.lastClass', { class: page.section.class }) }}
                    {{ $t('promotion.decideHelp') }}
                </p>
                <div v-if="!page.options.detain.length || (page.next_class && !page.options.promote.length)" class="alert alert-warning">
                    {{ $t('promotion.noSectionsNext', { year: page.next_year.name }) }}
                    <router-link :to="{ name: 'promotion' }">{{ $t('promotion.backToRollover') }}</router-link>
                </div>
            </template>

            <EmptyState v-if="!page.students.length" icon="users" :title="$t('classLists.noStudents')" />
            <form v-else id="promotion-form" novalidate @submit.prevent="apply">
                <FormErrors :errors="topErrors" />
                <div class="table-responsive">
                    <table class="table vm-table align-middle">
                        <caption class="visually-hidden">{{ $t('promotion.sectionTitle', { section: page.section.label }) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="text-end">{{ $t('classLists.roll') }}</th>
                                <th scope="col">{{ $t('students.name') }}</th>
                                <th scope="col">{{ $t('students.admissionNo') }}</th>
                                <th scope="col">{{ $t('promotion.decision') }}</th>
                                <th scope="col">{{ $t('promotion.nextSection') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in page.students" :key="row.id">
                                <td class="text-end">{{ row.roll_no ?? '—' }}</td>
                                <td>
                                    <router-link :to="{ name: 'student', params: { id: row.student.id } }">{{ row.student.name }}</router-link>
                                    <span v-if="rowErrors[row.id]" class="d-block small text-danger">{{ rowErrors[row.id] }}</span>
                                </td>
                                <td>{{ row.student.admission_no }}</td>
                                <template v-if="row.status === 'enrolled' && canDecide">
                                    <td>
                                        <select
                                            v-model="picks[row.id].decision"
                                            class="form-select form-select-sm"
                                            :class="{ 'is-invalid': rowErrors[row.id] }"
                                            :aria-label="$t('promotion.decisionFor', { name: row.student.name })"
                                            @change="decisionChanged(row)"
                                        >
                                            <option value="">{{ $t('promotion.decisions.later') }}</option>
                                            <option v-for="d in decisionsFor" :key="d" :value="d">{{ $t(`promotion.decisions.${d}`) }}</option>
                                        </select>
                                    </td>
                                    <td>
                                        <select
                                            v-if="['promote', 'detain'].includes(picks[row.id].decision)"
                                            v-model="picks[row.id].section"
                                            class="form-select form-select-sm"
                                            :class="{ 'is-invalid': rowErrors[row.id] }"
                                            :aria-label="$t('promotion.sectionFor', { name: row.student.name })"
                                        >
                                            <option value="">{{ $t('promotion.chooseSection') }}</option>
                                            <option v-for="s in page.options[picks[row.id].decision]" :key="s.id" :value="s.id">{{ s.label }}</option>
                                        </select>
                                        <span v-else class="text-body-secondary">—</span>
                                    </td>
                                </template>
                                <template v-else>
                                    <td>{{ $t(`students.enrollmentStatuses.${row.status}`) }}</td>
                                    <td>{{ row.went_to ?? '—' }}</td>
                                </template>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="canDecide && waiting.length" class="d-flex flex-wrap align-items-center gap-2">
                    <button type="submit" class="btn btn-primary" :disabled="busy || !chosen.length">{{ $t('promotion.apply', { count: chosen.length }, chosen.length) }}</button>
                    <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="resetPicks">{{ $t('promotion.reset') }}</button>
                </div>
            </form>

            <section v-if="page.batches.length" class="mt-4">
                <h2 class="h6">{{ $t('promotion.batches') }}</h2>
                <ul class="list-group">
                    <li v-for="batch in page.batches" :key="batch.id" class="list-group-item d-flex flex-wrap align-items-center gap-2">
                        <div class="flex-grow-1">
                            <span>{{ $t('promotion.batchDone', { when: formatDateTime(batch.done_at), what: batchSummary(batch) }) }}</span>
                            <span v-if="batch.undone_at" class="d-block small text-body-secondary">
                                {{ $t('promotion.batchUndone', { when: formatDateTime(batch.undone_at), reason: batch.undo_reason }) }}
                            </span>
                        </div>
                        <button v-if="batch.may_undo" type="button" class="btn btn-outline-danger btn-sm" :disabled="busy" @click="startUndo(batch)">{{ $t('promotion.undo') }}</button>
                    </li>
                </ul>
                <p class="small text-body-secondary mt-2">{{ $t('promotion.undoHelp', { year: page.next_year?.name ?? '' }) }}</p>
            </section>
        </template>

        <AppModal :open="undoing !== null" :title="$t('promotion.undoTitle')" @close="undoing = null">
            <form v-if="undoing" id="undo-form" novalidate @submit.prevent="undo">
                <p class="small text-body-secondary">{{ $t('promotion.undoMessage', { what: batchSummary(undoing) }) }}</p>
                <FormErrors :errors="undoErrors" />
                <TextField v-model="undoing.reason" :label="$t('classLists.reason')" :maxlength="300" :error="undoErrors.reason" required />
            </form>
            <template #footer>
                <button type="submit" form="undo-form" class="btn btn-danger" :disabled="busy">{{ $t('promotion.undoConfirm') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="undoing = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchPromotionSection, promoteSection, undoPromotion } from '@/api/students';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { confirmAction } from '@/utils/confirm';
import { formatDateTime } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * Promoting one section's students (decision 108): each still studying is promoted to the next
 * class (or passed out of the last), kept back, or left to decide later, into a section of the
 * next year. What was decided is listed in batches; a batch is taken back, for a reason, until
 * the next year's enrollments are used.
 */
export default {
    name: 'PromotionSectionPage',
    components: { AppModal, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, TextField },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return { page: null, picks: {}, error: null, errors: {}, sent: [], undoing: null, undoErrors: {}, busy: false };
    },
    computed: {
        canDecide() {
            return this.page?.next_year && this.page.year.status !== 'closed' && this.page.next_year.status !== 'closed';
        },
        /** The choices a student of this section has: up to the next class or passed out of the last, or kept back. */
        decisionsFor() {
            return this.page.next_class ? ['promote', 'detain'] : ['complete', 'detain'];
        },
        waiting() {
            return (this.page?.students ?? []).filter((row) => row.status === 'enrolled');
        },
        chosen() {
            return this.waiting.filter((row) => this.picks[row.id]?.decision);
        },
        /** `decisions.{i}` errors belong to the row sent at that place; the rest are shown above. */
        rowErrors() {
            const byRow = {};
            for (const [key, message] of Object.entries(this.errors)) {
                const match = key.match(/^decisions\.(\d+)/);
                if (match && this.sent[match[1]]) byRow[this.sent[match[1]]] = message;
            }
            return byRow;
        },
        topErrors() {
            return Object.fromEntries(Object.entries(this.errors).filter(([key]) => !/^decisions\.\d+/.test(key)));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDateTime,
        async load() {
            this.error = null;
            try {
                this.show(await fetchPromotionSection(this.id));
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        show(page) {
            this.page = page;
            this.resetPicks();
        },
        resetPicks() {
            this.errors = {};
            this.picks = Object.fromEntries(this.waiting.map((row) => [row.id, { decision: row.proposal.decision, section: row.proposal.section ?? '' }]));
        },
        /** Kept back: the section of the same name in the same class, when there is one. */
        decisionChanged(row) {
            const pick = this.picks[row.id];
            const options = this.page.options[pick.decision] ?? [];
            if (pick.decision === 'detain') {
                pick.section = options.find((s) => s.label === this.page.section.label)?.id ?? (options.length === 1 ? options[0].id : '');
            } else if (pick.decision === 'promote') {
                pick.section = row.proposal.section ?? (options.length === 1 ? options[0].id : '');
            } else {
                pick.section = '';
            }
        },
        batchSummary(batch) {
            return ['promote', 'detain', 'complete']
                .filter((d) => batch.counts[d])
                .map((d) => this.$t(`promotion.counted.${d}`, { count: batch.counts[d] }, batch.counts[d]))
                .join(', ');
        },
        async apply() {
            const decisions = this.chosen.map((row) => ({
                enrollment: row.id,
                decision: this.picks[row.id].decision,
                section: this.picks[row.id].section || null,
            }));
            const counts = decisions.reduce((c, d) => ({ ...c, [d.decision]: (c[d.decision] ?? 0) + 1 }), {});
            const ok = await confirmAction({
                title: this.$t('promotion.confirmTitle', { section: this.page.section.label, year: this.page.next_year.name }),
                message: this.$t('promotion.confirmMessage', { what: this.batchSummary({ counts }) }),
                confirmLabel: this.$t('promotion.confirm'),
            });
            if (!ok) return;
            this.busy = true;
            this.errors = {};
            this.sent = decisions.map((d) => d.enrollment);
            try {
                const result = await promoteSection(this.id, decisions);
                this.show(result.data);
                notifySuccess(this.$t('promotion.done', { count: result.meta.done }, result.meta.done));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startUndo(batch) {
            this.undoErrors = {};
            this.undoing = { ...batch, reason: '' };
        },
        async undo() {
            this.busy = true;
            this.undoErrors = {};
            try {
                this.show(await undoPromotion(this.undoing.id, this.undoing.reason));
                this.undoing = null;
                notifySuccess(this.$t('promotion.undone'));
            } catch (error) {
                const errors = fieldErrors(error, this.$t('errors.generic'));
                this.undoErrors = errors.batch ? { _: errors.batch } : errors;
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
