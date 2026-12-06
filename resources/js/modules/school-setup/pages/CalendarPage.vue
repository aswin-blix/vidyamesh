<template>
    <div>
        <PageHeader :title="$t('calendar.title')" :subtitle="$t('calendar.intro')" />

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load(year, classId)" />
        <EmptyState v-else-if="!years.length" icon="calendar" :title="$t('sections.noYears')" :text="$t('sections.noYearsHelp')" />
        <template v-else>
            <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
                <div class="me-auto" style="min-width: 12rem">
                    <SelectField :model-value="year" :label="$t('sections.year')" :options="yearOptions" @update:model-value="load($event, '')" />
                </div>
                <button v-if="canManage && !yearClosed && usualHolidays.length" type="button" class="btn btn-outline-primary mb-3" @click="startUsual">{{ $t('calendar.usual.add') }}</button>
                <button v-if="canManage && !yearClosed" type="button" class="btn btn-primary mb-3" @click="startAdd">{{ $t('calendar.add') }}</button>
            </div>
            <p v-if="yearClosed" class="small text-body-secondary">{{ $t('calendar.closedYear') }}</p>

            <div class="row g-3 mb-3">
                <section class="col-lg-6" aria-labelledby="working-days">
                    <div class="card h-100">
                        <div class="card-body">
                            <h2 id="working-days" class="h6">{{ $t('calendar.workingDays') }}</h2>
                            <SelectField :model-value="classId" :label="$t('calendar.countFor')" :options="countOptions" @update:model-value="load(year, $event)" />
                            <p class="mb-1">{{ $t('calendar.yearDays', { count: workingDays.year, year: yearName }, workingDays.year) }}</p>
                            <ul v-if="workingDays.terms.length" class="list-unstyled small text-body-secondary mb-0">
                                <li v-for="term in workingDays.terms" :key="term.name">{{ $t('calendar.termDays', { name: term.name, count: term.days }, term.days) }}</li>
                            </ul>
                        </div>
                    </div>
                </section>
                <section class="col-lg-6" aria-labelledby="weekly-offs">
                    <div class="card h-100">
                        <div class="card-body">
                            <h2 id="weekly-offs" class="h6">{{ $t('calendar.weeklyOffs') }}</h2>
                            <form v-if="canManage && !yearClosed" novalidate @submit.prevent="saveOffs">
                                <fieldset class="mb-2">
                                    <legend class="form-label fs-6">{{ $t('calendar.daysLegend') }}</legend>
                                    <div v-for="day in WEEKDAYS" :key="day" class="form-check form-check-inline">
                                        <input :id="`off-${day}`" v-model="offs.days" class="form-check-input" type="checkbox" :value="day">
                                        <label class="form-check-label" :for="`off-${day}`">{{ $t(`calendar.weekdays.${day}`) }}</label>
                                    </div>
                                </fieldset>
                                <fieldset v-if="!offs.days.includes(6)" class="mb-2">
                                    <legend class="form-label fs-6">{{ $t('calendar.saturdaysLegend') }}</legend>
                                    <div v-for="n in [1, 2, 3, 4, 5]" :key="n" class="form-check form-check-inline">
                                        <input :id="`saturday-${n}`" v-model="offs.saturdays" class="form-check-input" type="checkbox" :value="n">
                                        <label class="form-check-label" :for="`saturday-${n}`">{{ $t(`calendar.nth.${n}`) }}</label>
                                    </div>
                                </fieldset>
                                <p v-if="offsError" class="text-danger small">{{ offsError }}</p>
                                <button type="submit" class="btn btn-outline-primary btn-sm" :disabled="busy">{{ $t('calendar.saveOffs') }}</button>
                            </form>
                            <p v-else class="mb-0">{{ offsSummary }}</p>
                        </div>
                    </div>
                </section>
            </div>

            <EmptyState v-if="!entries.length" icon="calendar" :title="$t('calendar.empty')" :text="$t('calendar.emptyHelp')" />
            <div v-else class="table-responsive">
                <table class="table vm-table align-middle">
                    <caption class="visually-hidden">{{ $t('calendar.caption', { year: yearName }) }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('calendar.dates') }}</th>
                            <th scope="col">{{ $t('calendar.entryTitle') }}</th>
                            <th scope="col">{{ $t('calendar.kind') }}</th>
                            <th scope="col">{{ $t('calendar.for') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ $t('structure.actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="entry in entries" :key="entry.id" :class="{ 'text-body-secondary': entry.cancelled }">
                            <td class="text-nowrap">{{ dates(entry) }}</td>
                            <td>
                                {{ entry.title }}
                                <span v-if="entry.cancelled" class="badge text-bg-light ms-1">{{ $t('calendar.cancelled') }}</span>
                            </td>
                            <td>{{ $t(`calendar.kinds.${entry.kind}`) }}</td>
                            <td>{{ entry.classes ? entry.classes.map((c) => c.name).join(', ') : $t('calendar.wholeSchool') }}</td>
                            <td class="text-end text-nowrap">
                                <template v-if="!yearClosed && !entry.cancelled">
                                    <button v-if="canManage" type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('structure.edit')}: ${entry.title}`" @click="startEdit(entry)">{{ $t('structure.edit') }}</button>
                                    <button v-if="canCancel" type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('calendar.cancel')}: ${entry.title}`" :disabled="busy" @click="cancel(entry)">{{ $t('calendar.cancel') }}</button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <AppDrawer :open="form !== null" :title="form?.id ? $t('structure.editTitle', { name: form.savedTitle }) : $t('calendar.addTitle', { year: yearName })" @close="form = null">
            <form v-if="form" id="calendar-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <SelectField v-model="form.kind" :label="$t('calendar.kind')" :options="kindOptions" :placeholder="$t('calendar.chooseKind')" :hint="$t('calendar.kindHint')" :error="errors.kind" required />
                <TextField v-model="form.title" :label="$t('calendar.entryTitle')" :maxlength="120" :error="errors.title" required />
                <DateField v-model="form.starts_on" :label="$t('calendar.from')" :min="current?.starts_on" :max="current?.ends_on" :error="errors.starts_on" required />
                <DateField v-model="form.ends_on" :label="$t('calendar.to')" :min="form.starts_on || current?.starts_on" :max="current?.ends_on" :hint="$t('calendar.toHint')" :error="errors.ends_on" />
                <fieldset class="mb-3">
                    <legend class="form-label fs-6">{{ $t('calendar.for') }}</legend>
                    <div class="form-check">
                        <input id="for-school" v-model="form.someClasses" class="form-check-input" type="radio" :value="false">
                        <label class="form-check-label" for="for-school">{{ $t('calendar.wholeSchool') }}</label>
                    </div>
                    <div class="form-check">
                        <input id="for-classes" v-model="form.someClasses" class="form-check-input" type="radio" :value="true">
                        <label class="form-check-label" for="for-classes">{{ $t('calendar.someClasses') }}</label>
                    </div>
                </fieldset>
                <fieldset v-if="form.someClasses" class="mb-3">
                    <legend class="form-label fs-6">{{ $t('calendar.classes') }}</legend>
                    <div v-for="c in classes" :key="c.id" class="form-check form-check-inline">
                        <input :id="`class-${c.id}`" v-model="form.classes" class="form-check-input" type="checkbox" :value="c.id">
                        <label class="form-check-label" :for="`class-${c.id}`">{{ c.name }}</label>
                    </div>
                    <div v-if="errors.classes" class="text-danger small">{{ errors.classes }}</div>
                </fieldset>
            </form>
            <template #footer>
                <button type="submit" form="calendar-form" class="btn btn-primary" :disabled="busy">{{ $t('structure.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <UsualPicker
            :open="usualOpen"
            :title="$t('calendar.usual.add')"
            :help="$t('calendar.usual.help')"
            :items="usualHolidays"
            :busy="busy"
            :errors="errors"
            preselect
            @add="addUsual"
            @close="usualOpen = false"
        />
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchStructureList } from '@/api/structure';
import { addCalendarEntry, addUsualHolidays, cancelCalendarEntry, fetchCalendar, saveWeeklyOffs, updateCalendarEntry } from '@/api/calendar';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { formatDate } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import UsualPicker from '../components/UsualPicker.vue';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

const KINDS = ['holiday', 'working_day', 'event', 'closure'];

/**
 * Settings → School calendar (decision 89): a year's weekly offs, and its holidays, working days,
 * events and closures, for the whole school or some classes, with the working days they leave in
 * the year and each term. Entries are cancelled, never deleted; a closed year only shows.
 */
export default {
    name: 'CalendarPage',
    components: { AppDrawer, DateField, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField, UsualPicker },
    data() {
        return {
            WEEKDAYS: [1, 2, 3, 4, 5, 6, 7],
            year: null, years: [], classId: '', entries: [], classes: [], offs: { days: [], saturdays: [] }, workingDays: { year: 0, terms: [] }, usual: [], usualOpen: false,
            loading: true, error: null, form: null, errors: {}, offsError: null, busy: false,
        };
    },
    computed: {
        canManage() {
            return useSessionStore().can('school.calendar.manage');
        },
        canCancel() {
            return useSessionStore().can('school.calendar.cancel');
        },
        current() {
            return this.years.find((y) => y.id === this.year);
        },
        yearName() {
            return this.current?.name ?? '';
        },
        yearClosed() {
            return this.current?.status === 'closed';
        },
        yearOptions() {
            return this.years.map((y) => ({ value: y.id, label: y.is_current ? this.$t('sections.currentYear', { name: y.name }) : y.name }));
        },
        countOptions() {
            return [{ value: '', label: this.$t('calendar.wholeSchool') }, ...this.classes.map((c) => ({ value: c.id, label: c.name }))];
        },
        kindOptions() {
            return KINDS.map((kind) => ({ value: kind, label: this.$t(`calendar.kinds.${kind}`) }));
        },
        /** The holidays of the same date every year that fall in this year (decision 91), as the picker shows them. */
        usualHolidays() {
            return this.usual.map((h) => ({ key: h.key, label: h.title, detail: formatDate(h.date), taken: h.taken }));
        },
        offsSummary() {
            const parts = this.offs.days.map((d) => this.$t(`calendar.weekdays.${d}`));
            if (this.offs.saturdays.length) parts.push(this.$t('calendar.saturdaysOff', { list: this.offs.saturdays.map((n) => this.$t(`calendar.nth.${n}`)).join(', ') }));
            return parts.length ? parts.join('; ') : this.$t('calendar.noOffs');
        },
    },
    created() {
        this.load(null, '');
    },
    methods: {
        async load(year, classId) {
            this.loading = true;
            this.error = null;
            try {
                const [result, classes] = await Promise.all([fetchCalendar(year, classId), fetchStructureList('classes')]);
                this.entries = result.data;
                this.year = result.meta.year;
                this.years = result.meta.years;
                this.classId = result.meta.class ?? '';
                this.workingDays = result.meta.working_days ?? { year: 0, terms: [] };
                this.usual = result.meta.usual_holidays ?? [];
                this.offs = { days: [...(result.meta.weekly_offs?.days ?? [])], saturdays: [...(result.meta.weekly_offs?.saturdays ?? [])] };
                this.classes = classes.data.filter((c) => !c.archived);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        dates(entry) {
            return entry.starts_on === entry.ends_on ? formatDate(entry.starts_on) : `${formatDate(entry.starts_on)} – ${formatDate(entry.ends_on)}`;
        },
        async saveOffs() {
            this.busy = true;
            this.offsError = null;
            try {
                await saveWeeklyOffs(this.year, { days: this.offs.days, saturdays: this.offs.days.includes(6) ? [] : this.offs.saturdays });
                notifySuccess(this.$t('calendar.offsSaved'));
                await this.load(this.year, this.classId);
            } catch (error) {
                this.offsError = Object.values(fieldErrors(error, this.$t('errors.generic')))[0];
            } finally {
                this.busy = false;
            }
        },
        startAdd() {
            this.errors = {};
            this.form = { id: null, kind: '', title: '', starts_on: null, ends_on: null, someClasses: false, classes: [] };
        },
        startEdit(entry) {
            this.errors = {};
            this.form = {
                id: entry.id, savedTitle: entry.title, kind: entry.kind, title: entry.title, starts_on: entry.starts_on,
                ends_on: entry.ends_on === entry.starts_on ? null : entry.ends_on, someClasses: entry.classes !== null, classes: (entry.classes ?? []).map((c) => c.id),
            };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { form } = this;
            const body = { kind: form.kind, title: form.title, starts_on: form.starts_on, ends_on: form.ends_on || null, classes: form.someClasses ? form.classes : [] };
            try {
                if (form.id) {
                    await updateCalendarEntry(form.id, body);
                    notifySuccess(this.$t('structure.saved', { name: form.title }));
                } else {
                    await addCalendarEntry(this.year, body);
                    notifySuccess(this.$t('calendar.added', { name: form.title }));
                }
                this.form = null;
                await this.load(this.year, this.classId);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startUsual() {
            this.errors = {};
            this.usualOpen = true;
        },
        async addUsual(keys) {
            this.busy = true;
            this.errors = {};
            try {
                const added = await addUsualHolidays(this.year, keys);
                this.usualOpen = false;
                notifySuccess(this.$t('calendar.usual.added', { count: added.length }, added.length));
                await this.load(this.year, this.classId);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async cancel(entry) {
            const sure = await confirmAction({
                title: this.$t('calendar.cancelTitle', { name: entry.title }),
                message: this.$t('calendar.cancelMessage'),
                confirmLabel: this.$t('calendar.cancel'),
                danger: true,
            });
            if (!sure) return;
            this.busy = true;
            try {
                await cancelCalendarEntry(entry.id);
                notifySuccess(this.$t('calendar.cancelledDone', { name: entry.title }));
                await this.load(this.year, this.classId);
            } catch (error) {
                notifyError(Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
