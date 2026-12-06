<template>
    <div>
        <PageHeader :title="$t('academicYears.title')" :subtitle="$t('academicYears.intro')">
            <template #actions>
                <RouterLink v-if="$route.query.from === 'setup'" :to="{ name: 'setup' }" class="btn btn-outline-secondary">{{ $t('setup.back') }}</RouterLink>
                <button v-if="canManage && !loading && !error" type="button" class="btn btn-primary" @click="startYear(null)">{{ $t('academicYears.add') }}</button>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <EmptyState v-else-if="!years.length" icon="calendar" :title="$t('academicYears.empty')" :text="$t('academicYears.emptyHelp')" />

        <section v-for="year in years" v-else :key="year.id" class="card mb-3" :aria-labelledby="`year-${year.id}`">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <div class="me-auto">
                        <h2 :id="`year-${year.id}`" class="h5 mb-1">{{ year.name }}</h2>
                        <span class="badge me-1" :class="statusBadge(year.status)">{{ $t(`academicYears.statuses.${year.status}`) }}</span>
                        <span v-if="year.is_current" class="badge text-bg-primary">{{ $t('academicYears.current') }}</span>
                        <p class="small text-body-secondary mb-0 mt-1">{{ $t('academicYears.runs', { from: formatDate(year.starts_on), to: formatDate(year.ends_on) }) }}</p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button v-if="canManage && year.status === 'planned'" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('academicYears.activate')}: ${year.name}`" :disabled="busy" @click="activate(year)">{{ $t('academicYears.activate') }}</button>
                        <button v-if="canManage && year.status === 'active' && !year.is_current" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('academicYears.makeCurrent')}: ${year.name}`" :disabled="busy" @click="makeCurrent(year)">{{ $t('academicYears.makeCurrent') }}</button>
                        <button v-if="canClose && year.status === 'active' && !year.is_current" type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('academicYears.close')}: ${year.name}`" :disabled="busy" @click="close(year)">{{ $t('academicYears.close') }}</button>
                        <button v-if="canManage && year.status !== 'closed'" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('academicYears.edit')}: ${year.name}`" @click="startYear(year)">{{ $t('academicYears.edit') }}</button>
                    </div>
                </div>

                <p v-if="!year.terms.length" class="small text-body-secondary mb-0">{{ $t('academicYears.noTerms') }}</p>
                <div v-else class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('academicYears.termsOf', { name: year.name }) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('academicYears.term') }}</th>
                                <th scope="col">{{ $t('academicYears.from') }}</th>
                                <th scope="col">{{ $t('academicYears.to') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="term in year.terms" :key="term.id">
                                <td>{{ term.name }}</td>
                                <td>{{ formatDate(term.starts_on) }}</td>
                                <td>{{ formatDate(term.ends_on) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <AppDrawer :open="form !== null" :title="form?.id ? $t('academicYears.editTitle', { name: form.savedName }) : $t('academicYears.add')" @close="form = null">
            <form v-if="form" id="year-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <DateField v-model="form.starts_on" :label="$t('academicYears.startsOn')" :error="errors.starts_on" required />
                <DateField v-model="form.ends_on" :label="$t('academicYears.endsOn')" :min="form.starts_on" :error="errors.ends_on" :hint="$t('academicYears.endsOnHint', { months: maxMonths })" required />
                <TextField v-model="form.name" :label="$t('academicYears.name')" :hint="$t('academicYears.nameHint')" :error="errors.name" :maxlength="20" required @update:model-value="form.nameTouched = true" />

                <h3 class="h6 mt-4">{{ $t('academicYears.terms') }}</h3>
                <p class="small text-body-secondary">{{ form.status === 'active' ? $t('academicYears.termsHelpActive') : $t('academicYears.termsHelp') }}</p>
                <p v-if="errors.terms" class="small text-danger">{{ errors.terms }}</p>
                <fieldset v-for="(term, index) in form.terms" :key="term.key" class="border rounded p-3 mb-3">
                    <legend class="float-none w-auto px-1 fs-6 mb-0">{{ $t('academicYears.termNumber', { number: index + 1 }) }}</legend>
                    <TextField v-model="term.name" :label="$t('academicYears.termName')" :hint="index === 0 ? $t('academicYears.termNameHint') : null" :error="errors[`terms.${index}.name`]" :maxlength="50" required />
                    <DateField v-model="term.starts_on" :label="$t('academicYears.from')" :min="form.starts_on" :max="form.ends_on" :error="errors[`terms.${index}.starts_on`]" required />
                    <DateField v-model="term.ends_on" :label="$t('academicYears.to')" :min="term.starts_on || form.starts_on" :max="form.ends_on" :error="errors[`terms.${index}.ends_on`]" required />
                    <button v-if="!term.id || form.status === 'planned'" type="button" class="btn btn-outline-danger btn-sm" @click="form.terms.splice(index, 1)">{{ $t('academicYears.removeTerm', { number: index + 1 }) }}</button>
                </fieldset>
                <button v-if="form.terms.length < 12" type="button" class="btn btn-outline-primary btn-sm" @click="addTerm">{{ $t('academicYears.addTerm') }}</button>
            </form>
            <template #footer>
                <button type="submit" form="year-form" class="btn btn-primary" :disabled="busy">{{ $t('academicYears.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { activateAcademicYear, closeAcademicYear, createAcademicYear, fetchAcademicYears, makeAcademicYearCurrent, updateAcademicYear } from '@/api/academicYears';
import { errorMessage } from '@/api/client';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { formatDate } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

let nextKey = 0;

/** A form row for a term; `key` keeps the row's fields in place when another row is removed. */
function termRow(term = null) {
    nextKey += 1;
    return { key: nextKey, id: term?.id ?? null, name: term?.name ?? '', starts_on: term?.starts_on ?? null, ends_on: term?.ends_on ?? null };
}

/**
 * Settings → Academic years: the school's years and their terms (decision 81). A year is
 * planned, then active, then closed; one active year is the current one.
 */
export default {
    name: 'AcademicYearsPage',
    components: { AppDrawer, DateField, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, TextField },
    data() {
        return { years: [], maxMonths: 18, loading: true, error: null, form: null, errors: {}, busy: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('school.academic_year.manage');
        },
        canClose() {
            return useSessionStore().can('school.academic_year.close');
        },
    },
    watch: {
        'form.starts_on': 'suggestName',
        'form.ends_on': 'suggestName',
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        statusBadge(status) {
            return { planned: 'text-bg-light', active: 'text-bg-success', closed: 'text-bg-secondary' }[status];
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchAcademicYears();
                this.years = result.data;
                this.maxMonths = result.meta.max_months;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startYear(year) {
            this.errors = {};
            this.form = year
                ? { id: year.id, savedName: year.name, status: year.status, name: year.name, starts_on: year.starts_on, ends_on: year.ends_on, nameTouched: true, terms: year.terms.map(termRow) }
                : { id: null, status: 'planned', name: '', starts_on: null, ends_on: null, nameTouched: false, terms: [] };
        },
        /** "2026-27" from the dates, until the person types a name of their own. */
        suggestName() {
            const { form } = this;
            if (!form || form.nameTouched || !form.starts_on || !form.ends_on) return;
            const from = form.starts_on.slice(0, 4);
            const to = form.ends_on.slice(0, 4);
            form.name = from === to ? from : `${from}-${to.slice(2)}`;
        },
        addTerm() {
            this.form.terms.push(termRow());
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { form } = this;
            const body = {
                name: form.name,
                starts_on: form.starts_on,
                ends_on: form.ends_on,
                terms: form.terms.map((t) => ({ ...(t.id ? { id: t.id } : {}), name: t.name, starts_on: t.starts_on, ends_on: t.ends_on })),
            };
            try {
                if (form.id) {
                    await updateAcademicYear(form.id, body);
                } else {
                    await createAcademicYear(body);
                }
                this.form = null;
                notifySuccess(this.$t('academicYears.saved'));
                await this.load();
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async change(year, call, done, question) {
            if (!(await confirmAction(question))) return;
            this.busy = true;
            try {
                await call(year.id);
                notifySuccess(this.$t(done, { name: year.name }));
                await this.load();
            } catch (error) {
                notifyError(Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        activate(year) {
            const first = !this.years.some((y) => y.is_current);
            return this.change(year, activateAcademicYear, 'academicYears.activated', {
                title: this.$t('academicYears.activateTitle', { name: year.name }),
                message: this.$t(first ? 'academicYears.activateFirst' : 'academicYears.activateMessage'),
                confirmLabel: this.$t('academicYears.activate'),
            });
        },
        makeCurrent(year) {
            return this.change(year, makeAcademicYearCurrent, 'academicYears.madeCurrent', {
                title: this.$t('academicYears.makeCurrentTitle', { name: year.name }),
                message: this.$t('academicYears.makeCurrentMessage'),
                confirmLabel: this.$t('academicYears.makeCurrent'),
            });
        },
        close(year) {
            return this.change(year, closeAcademicYear, 'academicYears.closed', {
                title: this.$t('academicYears.closeTitle', { name: year.name }),
                message: this.$t('academicYears.closeMessage'),
                confirmLabel: this.$t('academicYears.close'),
                danger: true,
            });
        },
    },
};
</script>
