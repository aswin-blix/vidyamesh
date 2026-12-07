<template>
    <div>
        <PageHeader :title="$t('registers.title')" :subtitle="$t('registers.intro')" />

        <LoadingState v-if="years === null && !error" :rows="4" />
        <ErrorState v-else-if="years === null" :message="error" @retry="load" />
        <div v-else class="row g-3">
            <section v-for="register in registers" :key="register.key" class="col-lg-6" :aria-labelledby="`register-${register.key}`">
                <div class="card h-100">
                    <form class="card-body" novalidate @submit.prevent="print(register)">
                        <h2 :id="`register-${register.key}`" class="h6">{{ $t(`registers.${register.key}.title`) }}</h2>
                        <p class="small text-body-secondary">{{ $t(`registers.${register.key}.help`) }}</p>
                        <div class="row g-2">
                            <div v-if="yearOptions.length" class="col-12">
                                <SelectField
                                    :model-value="forms[register.key].year"
                                    :label="$t('registers.year')"
                                    :options="yearOptions"
                                    :placeholder="$t('registers.ownDates')"
                                    @update:model-value="(year) => chooseYear(register.key, year)"
                                />
                            </div>
                            <div class="col-sm-6">
                                <DateField v-model="forms[register.key].from" :label="$t(`registers.${register.key}.from`)" :error="errors[register.key].from" required @update:model-value="datesChanged(register.key)" />
                            </div>
                            <div class="col-sm-6">
                                <DateField v-model="forms[register.key].to" :label="$t(`registers.${register.key}.to`)" :min="forms[register.key].from" :error="errors[register.key].to" required @update:model-value="datesChanged(register.key)" />
                            </div>
                            <div class="col-sm-6">
                                <SelectField v-model="forms[register.key].language" :label="$t('registers.language')" :options="languageOptions" />
                            </div>
                        </div>
                        <p class="small text-body-secondary mt-2 mb-3">{{ $t('registers.layoutHint') }}</p>
                        <button type="submit" class="btn btn-primary" :disabled="printing !== null">
                            <span v-if="printing === register.key" class="spinner-border spinner-border-sm me-1" aria-hidden="true" />
                            {{ $t(`registers.${register.key}.print`) }}
                        </button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchStudentChoices, printAdmissionRegister, printTcRegister } from '@/api/students';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import SelectField from '@/components/form/SelectField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { blobMessage, saveDownload } from '@/utils/download';
import { todayIso } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

const REGISTERS = [
    { key: 'admissions', print: printAdmissionRegister, file: 'admission-register.pdf' },
    { key: 'tcs', print: printTcRegister, file: 'tc-register.pdf' },
];

/**
 * The statutory registers on paper (decision 109): the Admission and Withdrawal Register of the
 * students admitted in a period, and the TC register of the TCs issued in one, each drawn from
 * the school's layout (Settings → Document templates) in English, Tamil or Hindi.
 */
export default {
    name: 'RegistersPage',
    components: { DateField, ErrorState, LoadingState, PageHeader, SelectField },
    data() {
        const form = () => ({ year: '', from: null, to: null, language: 'en' });
        return {
            years: null,
            error: null,
            printing: null,
            forms: { admissions: form(), tcs: form() },
            errors: { admissions: {}, tcs: {} },
        };
    },
    computed: {
        registers() {
            return REGISTERS;
        },
        yearOptions() {
            return (this.years ?? []).map((y) => ({ value: y.id, label: y.name }));
        },
        languageOptions() {
            return ['en', 'ta', 'hi'].map((l) => ({ value: l, label: this.$t(`registers.languages.${l}`) }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.error = null;
            try {
                this.years = (await fetchStudentChoices()).years;
                // The current year by default, up to today while it runs.
                const current = this.years.find((y) => y.is_current) ?? this.years[0];
                if (current) {
                    REGISTERS.forEach((r) => this.chooseYear(r.key, current.id));
                }
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        chooseYear(key, yearId) {
            const year = this.years.find((y) => y.id === yearId);
            if (!year) {
                this.forms[key].year = '';
                return;
            }
            Object.assign(this.forms[key], { year: year.id, ...this.yearDates(year) });
        },
        /** A year's dates: its start, and its end or today while it runs. */
        yearDates(year) {
            const today = todayIso();
            return { from: year.starts_on, to: year.ends_on > today && year.starts_on <= today ? today : year.ends_on };
        },
        /** Dates typed or picked: the year stays chosen only while they are still its own. */
        datesChanged(key) {
            this.$nextTick(() => {
                const form = this.forms[key];
                const year = this.years.find((y) => y.id === form.year);
                const dates = year ? this.yearDates(year) : null;
                if (!dates || dates.from !== form.from || dates.to !== form.to) {
                    form.year = '';
                }
            });
        },
        async print(register) {
            const form = this.forms[register.key];
            this.errors[register.key] = {
                from: form.from ? null : this.$t('registers.dateNeeded'),
                to: form.to ? null : this.$t('registers.dateNeeded'),
            };
            if (!form.from || !form.to) return;
            this.printing = register.key;
            try {
                saveDownload(await register.print(form), register.file);
                notifySuccess(this.$t(`registers.${register.key}.printed`));
            } catch (error) {
                notifyError((await blobMessage(error)) || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.printing = null;
            }
        },
    },
};
</script>
