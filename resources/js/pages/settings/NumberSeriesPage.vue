<template>
    <div>
        <PageHeader :title="$t('numberSeries.title')" :subtitle="$t('numberSeries.intro')" />

        <LoadingState v-if="loading" :rows="3" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <EmptyState v-else-if="!series.length" icon="file" :title="$t('numberSeries.empty')" />
        <div v-else class="table-responsive">
            <table class="table vm-table align-middle">
                <caption class="visually-hidden">{{ $t('numberSeries.title') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ $t('numberSeries.series') }}</th>
                        <th scope="col">{{ $t('numberSeries.next') }}</th>
                        <th scope="col">{{ $t('numberSeries.reset') }}</th>
                        <th scope="col"><span class="visually-hidden">{{ $t('structure.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in series" :key="item.key">
                        <td>{{ item.label }}</td>
                        <td><code>{{ item.example }}</code></td>
                        <td>{{ $t(`numberSeries.resets.${item.reset_rule}`) }}</td>
                        <td class="text-end">
                            <button v-if="canEdit" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('structure.edit')}: ${item.label}`" @click="startEdit(item)">{{ $t('structure.edit') }}</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <AppDrawer :open="form !== null" :title="form ? $t('numberSeries.editTitle', { name: form.label }) : ''" @close="form = null">
            <form v-if="form" id="series-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <TextField v-model="form.prefix" :label="$t('numberSeries.prefix')" :hint="$t('numberSeries.affixHint')" :maxlength="40" :error="errors.prefix" />
                <TextField v-model="form.padding" type="number" :label="$t('numberSeries.padding')" :hint="$t('numberSeries.paddingHint')" :error="errors.padding" required />
                <TextField v-model="form.suffix" :label="$t('numberSeries.suffix')" :maxlength="40" :error="errors.suffix" />
                <SelectField v-model="form.reset_rule" :label="$t('numberSeries.reset')" :options="resetOptions" :error="errors.reset_rule" required />
                <TextField v-if="form.reset_rule === 'never'" v-model="form.next_value" type="number" :label="$t('numberSeries.nextValue')" :hint="$t('numberSeries.nextValueHint', { value: form.saved_next })" :error="errors.next_value" required />
                <p class="small">{{ $t('numberSeries.preview') }} <code>{{ preview }}</code></p>
            </form>
            <template #footer>
                <button type="submit" form="series-form" class="btn btn-primary" :disabled="busy">{{ $t('structure.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchNumberSeries, updateNumberSeries } from '@/api/numberSeries';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * Settings → Number series: how the school's numbers look, such as admission numbers (decision 90),
 * and the next number of a series that never resets. A number only moves forward.
 */
export default {
    name: 'NumberSeriesPage',
    components: { AppDrawer, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return { series: [], loading: true, error: null, form: null, errors: {}, busy: false };
    },
    computed: {
        canEdit() {
            return useSessionStore().can('sequences.series.edit');
        },
        resetOptions() {
            return ['never', 'yearly', 'per_period'].map((r) => ({ value: r, label: this.$t(`numberSeries.resets.${r}`) }));
        },
        /** The next number as it will look, with this year for {year} and this financial year for {period}. */
        preview() {
            const { form } = this;
            const tokens = (text) => (text || '').replaceAll('{year}', form.year).replaceAll('{period}', form.period);
            const value = String(form.reset_rule === 'never' ? form.next_value || 1 : 1).padStart(Number(form.padding) || 1, '0');
            return `${tokens(form.prefix)}${value}${tokens(form.suffix)}`;
        },
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.series = await fetchNumberSeries();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startEdit(item) {
            this.errors = {};
            this.form = {
                key: item.key, label: item.label, prefix: item.prefix, suffix: item.suffix, padding: item.padding, reset_rule: item.reset_rule,
                next_value: item.next_value, saved_next: item.next_value, period: item.example_period, year: String(new Date().getFullYear()),
            };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { form } = this;
            const body = { prefix: form.prefix || null, suffix: form.suffix || null, padding: Number(form.padding), reset_rule: form.reset_rule };
            if (form.reset_rule === 'never' && Number(form.next_value) !== form.saved_next) body.next_value = Number(form.next_value);
            try {
                await updateNumberSeries(form.key, body);
                notifySuccess(this.$t('structure.saved', { name: form.label }));
                this.form = null;
                await this.load();
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
