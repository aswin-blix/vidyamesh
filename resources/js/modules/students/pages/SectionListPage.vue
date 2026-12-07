<template>
    <div>
        <LoadingState v-if="!section && !error" :rows="8" />
        <ErrorState v-else-if="!section" :message="error" @retry="load" />
        <template v-else>
            <PageHeader :title="section.label" :subtitle="$t('classLists.sectionSubtitle', { year: section.year.name, count: section.students.length }, section.students.length)">
                <template v-if="canChange" #actions>
                    <button type="button" class="btn btn-outline-primary" :disabled="busy || !section.students.length" @click="startRoll">{{ $t('classLists.numberRoll') }}</button>
                    <button type="button" class="btn btn-outline-primary" :disabled="busy || !section.students.length" @click="houses">{{ $t('classLists.fillHouses') }}</button>
                </template>
            </PageHeader>
            <p v-if="!section.year.open" class="small text-body-secondary">{{ $t('classLists.closedYear') }}</p>
            <p v-if="section.subjects.length" class="mb-2">
                <span class="text-body-secondary">{{ $t('classLists.everyoneTakes') }}</span>
                {{ section.subjects.map((s) => s.name).join(', ') }}
            </p>
            <p v-if="canChange && section.groups.length" class="small text-body-secondary">{{ $t('classLists.choicesHelp') }}</p>

            <EmptyState v-if="!section.students.length" icon="users" :title="$t('classLists.noStudents')" />
            <form v-else id="choices-form" novalidate @submit.prevent="saveChoices">
                <FormErrors :errors="errors" />
                <div class="table-responsive">
                    <table class="table vm-table align-middle">
                        <caption class="visually-hidden">{{ $t('classLists.sectionCaption', { section: section.label }) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="text-end">{{ $t('classLists.roll') }}</th>
                                <th scope="col">{{ $t('students.name') }}</th>
                                <th scope="col">{{ $t('students.admissionNo') }}</th>
                                <th scope="col">{{ $t('classLists.house') }}</th>
                                <th v-for="group in section.groups" :key="group.key" scope="col">{{ group.name }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in section.students" :key="row.id">
                                <td class="text-end">{{ row.roll_no ?? '—' }}</td>
                                <td>
                                    <router-link :to="{ name: 'student', params: { id: row.student.id } }">{{ row.student.name }}</router-link>
                                    <span v-if="row.status !== 'enrolled'" class="d-block small text-body-secondary">{{ $t(`classLists.decided.${row.status}`) }}</span>
                                </td>
                                <td>{{ row.student.admission_no }}</td>
                                <td>
                                    <span v-if="row.house" class="d-inline-flex align-items-center gap-1">
                                        <span class="vm-house-dot" :style="{ background: row.house.colour || 'var(--bs-secondary)' }" aria-hidden="true" />{{ row.house.name }}
                                    </span>
                                    <span v-else class="text-body-secondary">—</span>
                                </td>
                                <td v-for="group in section.groups" :key="group.key">
                                    <select
                                        v-if="canChange && row.status === 'enrolled'"
                                        v-model="picks[row.id][group.key]"
                                        class="form-select form-select-sm"
                                        :class="{ 'is-invalid': errors[`choices.${row.id}`] }"
                                        :aria-label="`${group.name}: ${row.student.name}`"
                                    >
                                        <option value="">{{ $t('classLists.notChosen') }}</option>
                                        <option v-for="subject in group.subjects" :key="subject.id" :value="subject.id">{{ subject.name }}</option>
                                    </select>
                                    <span v-else>{{ chosenName(group, row) }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="canChange && section.groups.length" class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary" :disabled="busy || !dirty">{{ $t('classLists.saveChoices') }}</button>
                    <button type="button" class="btn btn-outline-secondary" :disabled="busy || !dirty" @click="resetPicks">{{ $t('classLists.undoChoices') }}</button>
                </div>
            </form>
        </template>

        <AppModal :open="roll !== null" :title="$t('classLists.numberRollTitle', { section: section?.label })" @close="roll = null">
            <form v-if="roll" id="roll-form" novalidate @submit.prevent="numberRoll">
                <p class="small text-body-secondary">{{ $t('classLists.numberRollHelp') }}</p>
                <FormErrors :errors="rollErrors" />
                <SelectField v-model="roll.rule" :label="$t('classLists.rule')" :options="ruleOptions" :error="rollErrors.rule" required />
            </form>
            <template #footer>
                <button type="submit" form="roll-form" class="btn btn-primary" :disabled="busy">{{ $t('classLists.numberRollConfirm') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="roll = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchSectionList, fillHouses, numberRoll, saveSectionChoices } from '@/api/students';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { notifyError, notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

const RULES = ['name', 'girls_first', 'boys_first', 'admission_no'];

/**
 * A section's class list (decision 92): roll numbers, houses and each student's subject choices.
 * The office numbers the roll by a rule, fills in houses, and sets everyone's choices in one table.
 */
export default {
    name: 'SectionListPage',
    components: { AppModal, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return { section: null, houseCount: 0, picks: {}, error: null, errors: {}, roll: null, rollErrors: {}, busy: false };
    },
    computed: {
        canChange() {
            return useSessionStore().can('students.enrollment.edit') && this.section?.year.open;
        },
        ruleOptions() {
            return RULES.map((rule) => ({ value: rule, label: this.$t(`classLists.rules.${rule}`) }));
        },
        /** Choices changed since the page was loaded, by enrollment, then group: only those are sent. */
        changes() {
            const changes = {};
            for (const row of this.section?.students ?? []) {
                for (const group of this.section.groups) {
                    const now = this.picks[row.id]?.[group.key] || null;
                    if (now !== (row.choices[group.key] ?? null)) (changes[row.id] ??= {})[group.key] = now;
                }
            }
            return changes;
        },
        dirty() {
            return Object.keys(this.changes).length > 0;
        },
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.error = null;
            try {
                this.show(await fetchSectionList(this.id));
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        show(result) {
            this.section = result.data;
            this.houseCount = result.meta.houses;
            this.resetPicks();
        },
        resetPicks() {
            this.errors = {};
            this.picks = Object.fromEntries(this.section.students.map((row) => [
                row.id, Object.fromEntries(this.section.groups.map((g) => [g.key, row.choices[g.key] ?? ''])),
            ]));
        },
        chosenName(group, row) {
            return group.subjects.find((s) => s.id === row.choices[group.key])?.name ?? '—';
        },
        startRoll() {
            this.rollErrors = {};
            this.roll = { rule: 'name' };
        },
        async numberRoll() {
            this.busy = true;
            this.rollErrors = {};
            try {
                const result = await numberRoll(this.id, this.roll.rule);
                this.roll = null;
                this.show(result);
                notifySuccess(this.$t('classLists.numbered', { count: result.meta.changed }, result.meta.changed));
            } catch (error) {
                this.rollErrors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async houses() {
            if (!this.houseCount) {
                notifyError(this.$t('classLists.noHouses'));
                return;
            }
            const ok = await confirmAction({
                title: this.$t('classLists.fillHousesTitle', { section: this.section.label }),
                message: this.$t('classLists.fillHousesMessage'),
                confirmLabel: this.$t('classLists.fillHouses'),
            });
            if (!ok) return;
            this.busy = true;
            try {
                const result = await fillHouses(this.id);
                this.show(result);
                notifySuccess(this.$t('classLists.housesFilled', { count: result.meta.changed }, result.meta.changed));
            } catch (error) {
                notifyError(Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async saveChoices() {
            this.busy = true;
            this.errors = {};
            try {
                this.show(await saveSectionChoices(this.id, this.changes));
                notifySuccess(this.$t('classLists.choicesSaved', { section: this.section.label }));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>

<style scoped>
.vm-house-dot {
    display: inline-block;
    width: 0.75rem;
    height: 0.75rem;
    border-radius: 50%;
}
</style>
