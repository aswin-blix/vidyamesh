<template>
    <div>
        <PageHeader :title="$t('promotion.title')" :subtitle="$t('promotion.intro')">
            <template v-if="overview && overview.years.length > 1" #actions>
                <SelectField v-model="yearId" :label="$t('promotion.year')" :options="yearOptions" @update:model-value="load" />
            </template>
        </PageHeader>

        <LoadingState v-if="!overview && !error" :rows="6" />
        <ErrorState v-else-if="!overview && error" :message="error" @retry="load" />
        <EmptyState v-else-if="overview === false" icon="calendar" :title="$t('promotion.noYear')" />
        <template v-else-if="overview">
            <ol class="list-unstyled vm-steps">
                <!-- 1. The next year -->
                <li class="card mb-3">
                    <div class="card-body">
                        <h2 class="h6">{{ $t('promotion.steps.nextYear') }}</h2>
                        <template v-if="next">
                            <p class="mb-0">
                                {{ $t('promotion.nextYearIs', { year: year.name, next: next.name }) }}
                                <span class="badge text-bg-light ms-1">{{ $t(`academicYears.statuses.${next.status}`) }}</span>
                            </p>
                        </template>
                        <template v-else>
                            <p class="mb-2">{{ $t('promotion.noNextYear', { year: year.name }) }}</p>
                            <router-link v-can="'school.academic_year.manage'" :to="{ name: 'academic-years' }" class="btn btn-outline-primary btn-sm">{{ $t('promotion.addNextYear') }}</router-link>
                        </template>
                    </div>
                </li>

                <!-- 2. Its set-up, copied from this year -->
                <li class="card mb-3">
                    <div class="card-body">
                        <h2 class="h6">{{ $t('promotion.steps.setUp') }}</h2>
                        <template v-if="next">
                            <p class="small text-body-secondary">{{ $t('promotion.setUpHelp', { year: year.name, next: next.name }) }}</p>
                            <dl class="row mb-2 small">
                                <dt class="col-sm-4">{{ $t('promotion.counts.sections') }}</dt>
                                <dd class="col-sm-8" data-testid="next-sections">{{ next.sections }}</dd>
                                <dt class="col-sm-4">{{ $t('promotion.counts.classSubjects') }}</dt>
                                <dd class="col-sm-8">{{ next.class_subjects }}</dd>
                                <dt class="col-sm-4">{{ $t('promotion.counts.batches') }}</dt>
                                <dd class="col-sm-8">{{ next.batches }}</dd>
                            </dl>
                            <div v-if="next.status !== 'closed'" class="d-flex flex-wrap gap-2">
                                <button v-can="'school.structure.manage'" type="button" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="copy('sections')">{{ $t('promotion.copy.sections') }}</button>
                                <button v-can="'school.structure.manage'" type="button" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="copy('classSubjects')">{{ $t('promotion.copy.classSubjects') }}</button>
                                <button v-can="'school.structure.manage'" type="button" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="copy('batches')">{{ $t('promotion.copy.batches') }}</button>
                                <button v-can="'staff.allocation.manage'" type="button" class="btn btn-outline-primary btn-sm" :disabled="busy || !next.sections" @click="copy('teaching')">{{ $t('promotion.copy.teaching') }}</button>
                            </div>
                        </template>
                        <p v-else class="small text-body-secondary mb-0">{{ $t('promotion.afterNextYear') }}</p>
                    </div>
                </li>

                <!-- 3. Each section's students -->
                <li class="card mb-3">
                    <div class="card-body">
                        <h2 class="h6">{{ $t('promotion.steps.promote') }}</h2>
                        <p class="small text-body-secondary">{{ $t('promotion.promoteHelp') }}</p>
                        <p v-if="waiting" class="small">{{ $t('promotion.stillWaiting', { count: waiting }, waiting) }}</p>
                        <p v-else-if="overview.sections.length" class="small">{{ $t('promotion.allDecided') }}</p>
                        <EmptyState v-if="!overview.sections.length" icon="users" :title="$t('promotion.noSections', { year: year.name })" />
                        <div v-else class="table-responsive">
                            <table class="table vm-table align-middle mb-0">
                                <caption class="visually-hidden">{{ $t('promotion.sectionsCaption', { year: year.name }) }}</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">{{ $t('promotion.section') }}</th>
                                        <th scope="col" class="text-end">{{ $t('promotion.counts.waiting') }}</th>
                                        <th scope="col" class="text-end">{{ $t('promotion.counts.promoted') }}</th>
                                        <th scope="col" class="text-end">{{ $t('promotion.counts.detained') }}</th>
                                        <th scope="col" class="text-end">{{ $t('promotion.counts.completed') }}</th>
                                        <th scope="col" class="text-end">{{ $t('promotion.counts.left') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in overview.sections" :key="row.id">
                                        <td><router-link :to="{ name: 'promotion-section', params: { id: row.id } }">{{ row.label }}</router-link></td>
                                        <td class="text-end" :class="{ 'fw-semibold': row.waiting }">{{ row.waiting }}</td>
                                        <td class="text-end">{{ row.promoted }}</td>
                                        <td class="text-end">{{ row.detained }}</td>
                                        <td class="text-end">{{ row.completed }}</td>
                                        <td class="text-end">{{ row.left }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </li>

                <!-- 4. The new year starts; this one closes -->
                <li class="card mb-3">
                    <div class="card-body">
                        <h2 class="h6">{{ $t('promotion.steps.start') }}</h2>
                        <template v-if="next">
                            <p class="small text-body-secondary">{{ $t('promotion.startHelp', { year: year.name, next: next.name }) }}</p>
                            <div class="d-flex flex-wrap gap-2">
                                <button v-if="next.status === 'planned'" v-can="'school.academic_year.manage'" type="button" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="activate">
                                    {{ $t('promotion.activate', { year: next.name }) }}
                                </button>
                                <button v-if="next.status === 'active' && !next.is_current" v-can="'school.academic_year.manage'" type="button" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="makeCurrent">
                                    {{ $t('promotion.makeCurrent', { year: next.name }) }}
                                </button>
                                <button v-if="year.status === 'active' && !year.is_current" v-can="'school.academic_year.close'" type="button" class="btn btn-outline-danger btn-sm" :disabled="busy" @click="close">
                                    {{ $t('promotion.close', { year: year.name }) }}
                                </button>
                            </div>
                            <p v-if="next.is_current" class="small mb-0 mt-2">{{ $t('promotion.nextIsCurrent', { year: next.name }) }}</p>
                            <p v-if="year.status === 'closed'" class="small mb-0 mt-2">{{ $t('promotion.closed', { year: year.name }) }}</p>
                        </template>
                        <p v-else class="small text-body-secondary mb-0">{{ $t('promotion.afterNextYear') }}</p>
                    </div>
                </li>
            </ol>
        </template>
    </div>
</template>

<script>
import { activateAcademicYear, closeAcademicYear, makeAcademicYearCurrent } from '@/api/academicYears';
import { errorMessage } from '@/api/client';
import { copyTeaching } from '@/api/staff';
import { copyBatches, copyClassSubjects, copySections } from '@/api/structure';
import { fetchPromotionOverview } from '@/api/students';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import SelectField from '@/components/form/SelectField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { confirmAction } from '@/utils/confirm';
import { notifyError, notifySuccess } from '@/utils/notify';

function firstError(error, fallback) {
    return Object.values(error.response?.data?.errors ?? {})[0]?.[0] || errorMessage(error) || fallback;
}

/**
 * The year-end rollover (decision 108; document 09, Section 4), in four steps: the next year
 * exists; its sections, subjects, batches and teachers are copied from this one; each section's
 * students are promoted, kept back or passed out; then the next year is opened and made current,
 * and this one closed. Each step uses the screens' own endpoints, so the same rules apply.
 */
export default {
    name: 'PromotionPage',
    components: { EmptyState, ErrorState, LoadingState, PageHeader, SelectField },
    data() {
        // `overview` is null while loading and false when the school has no academic year yet.
        return { overview: null, yearId: null, error: null, busy: false };
    },
    computed: {
        year() {
            return this.overview?.year;
        },
        next() {
            return this.overview?.next_year;
        },
        yearOptions() {
            return (this.overview?.years ?? []).map((y) => ({ value: y.id, label: y.name }));
        },
        waiting() {
            return (this.overview?.sections ?? []).reduce((sum, s) => sum + s.waiting, 0);
        },
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.error = null;
            try {
                const overview = await fetchPromotionOverview(this.yearId);
                this.overview = overview ?? false;
                // Stay on this year even after the next one becomes current.
                if (overview) this.yearId = overview.year.id;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        async run(work) {
            this.busy = true;
            try {
                await work();
                await this.load();
            } catch (error) {
                notifyError(firstError(error, this.$t('errors.generic')));
            } finally {
                this.busy = false;
            }
        },
        copy(what) {
            const from = this.year.id;
            const to = this.next.id;
            return this.run(async () => {
                if (what === 'teaching') {
                    const result = await copyTeaching(from, to);
                    notifySuccess(this.$t('staff.teaching.copied', { count: result.meta.given }, result.meta.given));
                    return;
                }
                const action = { sections: copySections, classSubjects: copyClassSubjects, batches: copyBatches }[what];
                const result = await action(to, from);
                notifySuccess(this.$t(`${what}.copied`, { added: result.added, skipped: result.skipped }));
            });
        },
        async activate() {
            const ok = await confirmAction({
                title: this.$t('promotion.activate', { year: this.next.name }),
                message: this.$t('promotion.activateMessage', { year: this.next.name }),
                confirmLabel: this.$t('promotion.activateConfirm'),
            });
            if (ok) await this.run(() => activateAcademicYear(this.next.id));
        },
        async makeCurrent() {
            const ok = await confirmAction({
                title: this.$t('promotion.makeCurrent', { year: this.next.name }),
                message: this.waiting
                    ? this.$t('promotion.makeCurrentWaiting', { year: this.next.name, count: this.waiting }, this.waiting)
                    : this.$t('promotion.makeCurrentMessage', { year: this.next.name }),
                confirmLabel: this.$t('promotion.makeCurrentConfirm'),
            });
            if (ok) await this.run(() => makeAcademicYearCurrent(this.next.id));
        },
        async close() {
            const ok = await confirmAction({
                title: this.$t('promotion.close', { year: this.year.name }),
                message: this.waiting
                    ? this.$t('promotion.closeWaiting', { year: this.year.name, count: this.waiting }, this.waiting)
                    : this.$t('promotion.closeMessage', { year: this.year.name }),
                confirmLabel: this.$t('promotion.closeConfirm'),
                danger: true,
            });
            if (ok) await this.run(() => closeAcademicYear(this.year.id));
        },
    },
};
</script>
