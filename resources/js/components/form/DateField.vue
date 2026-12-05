<template>
    <div class="mb-3 position-relative">
        <label :for="id" class="form-label">{{ label }}<span v-if="required" class="text-danger" aria-hidden="true"> *</span></label>
        <div class="input-group" :class="{ 'has-validation': shownError }">
            <input
                :id="id"
                v-model="text"
                class="form-control"
                :class="{ 'is-invalid': shownError }"
                placeholder="DD/MM/YYYY"
                inputmode="numeric"
                autocomplete="off"
                :required="required"
                :aria-invalid="shownError ? 'true' : null"
                :aria-describedby="`${id}-hint`"
                @blur="commit"
                @keydown.enter.prevent="commit"
            >
            <button
                type="button"
                class="btn btn-outline-secondary"
                :aria-label="$t('form.date.openCalendar')"
                :aria-expanded="calendarOpen"
                @click="toggleCalendar"
            >
                <AppIcon name="calendar" />
            </button>
            <div v-if="shownError" class="invalid-feedback">{{ shownError }}</div>
        </div>
        <div :id="`${id}-hint`" class="form-text">{{ hint || $t('form.date.format') }}</div>

        <div v-if="calendarOpen" ref="calendar" class="vm-calendar" role="dialog" :aria-label="$t('form.date.calendar')" @keydown.esc="calendarOpen = false">
            <div class="d-flex align-items-center justify-content-between mb-1">
                <button type="button" class="btn btn-sm btn-light" :aria-label="$t('form.date.previousMonth')" @click="moveMonth(-1)"><AppIcon name="chevronLeft" /></button>
                <span class="fw-semibold" aria-live="polite">{{ monthLabel }}</span>
                <button type="button" class="btn btn-sm btn-light" :aria-label="$t('form.date.nextMonth')" @click="moveMonth(1)"><AppIcon name="chevronRight" /></button>
            </div>
            <table>
                <thead>
                    <tr><th v-for="day in weekdays" :key="day" class="small text-body-secondary fw-normal">{{ day }}</th></tr>
                </thead>
                <tbody>
                    <tr v-for="(week, w) in weeks" :key="w">
                        <td v-for="(cell, c) in week" :key="c">
                            <button
                                v-if="cell"
                                type="button"
                                class="vm-day"
                                :class="{ 'vm-selected': cell.iso === modelValue, 'vm-today': cell.iso === today }"
                                :disabled="isOutside(cell.iso)"
                                :aria-label="formatDate(cell.iso)"
                                :aria-pressed="cell.iso === modelValue"
                                @click="pick(cell.iso)"
                            >
                                {{ cell.day }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script>
import AppIcon from '@/components/ui/AppIcon.vue';
import { formatDate, parseDate, todayIso } from '@/utils/format';
import { nextFieldId } from './fieldId';

/**
 * A date typed as DD/MM/YYYY, with a calendar to pick from (decision 51).
 * v-model is 'YYYY-MM-DD' or null. Date-only: no time zone shift.
 */
export default {
    name: 'DateField',
    components: { AppIcon },
    props: {
        modelValue: { type: String, default: null },
        label: { type: String, required: true },
        min: { type: String, default: null },
        max: { type: String, default: null },
        error: { type: String, default: null },
        hint: { type: String, default: null },
        required: { type: Boolean, default: false },
    },
    emits: ['update:modelValue'],
    data() {
        const today = todayIso();
        const shown = (this.modelValue || today).slice(0, 7).split('-').map(Number);

        return {
            id: nextFieldId(),
            text: formatDate(this.modelValue),
            localError: null,
            calendarOpen: false,
            today,
            year: shown[0],
            month: shown[1],
        };
    },
    computed: {
        shownError() {
            return this.localError || this.error;
        },
        weekdays() {
            // Monday first, as Indian calendars print.
            const base = new Date(Date.UTC(2024, 0, 1));
            return Array.from({ length: 7 }, (_, i) => new Intl.DateTimeFormat(this.$i18n.locale, { weekday: 'narrow', timeZone: 'UTC' })
                .format(new Date(base.getTime() + i * 86400000)));
        },
        monthLabel() {
            return new Intl.DateTimeFormat(this.$i18n.locale, { month: 'long', year: 'numeric', timeZone: 'UTC' })
                .format(new Date(Date.UTC(this.year, this.month - 1, 1)));
        },
        weeks() {
            const first = new Date(Date.UTC(this.year, this.month - 1, 1));
            const days = new Date(Date.UTC(this.year, this.month, 0)).getUTCDate();
            const offset = (first.getUTCDay() + 6) % 7;
            const cells = Array(offset).fill(null);
            for (let day = 1; day <= days; day++) {
                cells.push({ day, iso: `${this.year}-${String(this.month).padStart(2, '0')}-${String(day).padStart(2, '0')}` });
            }
            while (cells.length % 7) cells.push(null);
            return Array.from({ length: cells.length / 7 }, (_, i) => cells.slice(i * 7, i * 7 + 7));
        },
    },
    watch: {
        modelValue(value) {
            this.text = formatDate(value);
        },
    },
    methods: {
        formatDate,
        isOutside(iso) {
            return (this.min && iso < this.min) || (this.max && iso > this.max);
        },
        commit() {
            if (this.text.trim() === '') {
                this.localError = null;
                this.$emit('update:modelValue', null);
                return;
            }
            const iso = parseDate(this.text);
            if (!iso) {
                this.localError = this.$t('form.date.invalid');
                return;
            }
            if (this.isOutside(iso)) {
                this.localError = this.$t('form.date.outOfRange');
                return;
            }
            this.localError = null;
            this.text = formatDate(iso);
            this.$emit('update:modelValue', iso);
        },
        pick(iso) {
            this.localError = null;
            this.calendarOpen = false;
            this.$emit('update:modelValue', iso);
        },
        toggleCalendar() {
            this.calendarOpen = !this.calendarOpen;
            if (this.calendarOpen) {
                this.$nextTick(() => this.$refs.calendar?.querySelector('.vm-selected, .vm-today, .vm-day')?.focus());
            }
        },
        moveMonth(step) {
            const next = this.month + step;
            this.year += Math.floor((next - 1) / 12);
            this.month = ((next - 1 + 12) % 12) + 1;
        },
    },
};
</script>
