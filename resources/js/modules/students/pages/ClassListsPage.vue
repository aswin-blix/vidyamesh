<template>
    <div>
        <PageHeader :title="$t('classLists.title')" :subtitle="$t('classLists.intro')" />

        <LoadingState v-if="loading && !lists" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load(year)" />
        <EmptyState v-else-if="!years.length || !lists" icon="calendar" :title="$t('sections.noYears')" :text="$t('students.noYearsHelp')" />
        <template v-else>
            <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
                <div style="min-width: 12rem">
                    <SelectField :model-value="year" :label="$t('sections.year')" :options="yearOptions" @update:model-value="load" />
                </div>
            </div>
            <p v-if="!lists.year.open" class="small text-body-secondary">{{ $t('classLists.closedYear') }}</p>

            <section class="mb-4" aria-labelledby="class-lists-sections">
                <h2 id="class-lists-sections" class="h5">{{ $t('classLists.sections') }}</h2>
                <EmptyState v-if="!lists.sections.length" icon="users" :title="$t('classLists.noSections')" />
                <div v-else class="table-responsive">
                    <table class="table vm-table align-middle">
                        <caption class="visually-hidden">{{ $t('classLists.sectionsCaption', { year: lists.year.name }) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('students.section') }}</th>
                                <th scope="col" class="text-end">{{ $t('classLists.students') }}</th>
                                <th scope="col">{{ $t('classLists.rollNumbers') }}</th>
                                <th scope="col">{{ $t('classLists.houses') }}</th>
                                <th scope="col">{{ $t('classLists.choices') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="section in lists.sections" :key="section.id">
                                <td><router-link :to="{ name: 'class-list-section', params: { id: section.id } }">{{ section.label }}</router-link></td>
                                <td class="text-end">{{ section.students }}</td>
                                <td>{{ done(section.with_roll, section.students) }}</td>
                                <td>{{ done(section.with_house, section.students) }}</td>
                                <td>{{ section.with_choices === null ? $t('classLists.noChoices') : done(section.with_choices, section.students) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section aria-labelledby="class-lists-batches">
                <h2 id="class-lists-batches" class="h5">{{ $t('classLists.batches') }}</h2>
                <EmptyState v-if="!lists.batches.length" icon="layers" :title="$t('batches.empty')" :text="$t('batches.emptyHelp')" />
                <div v-else class="table-responsive">
                    <table class="table vm-table align-middle">
                        <caption class="visually-hidden">{{ $t('batches.caption', { year: lists.year.name }) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('batches.name') }}</th>
                                <th scope="col">{{ $t('batches.kind') }}</th>
                                <th scope="col">{{ $t('batches.subject') }}</th>
                                <th scope="col" class="text-end">{{ $t('classLists.members') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="batch in lists.batches" :key="batch.id">
                                <td><router-link :to="{ name: 'class-list-batch', params: { id: batch.id } }">{{ batch.name }}</router-link></td>
                                <td>{{ $t(`batches.kinds.${batch.kind}`) }}</td>
                                <td>{{ batch.subject || '—' }}</td>
                                <td class="text-end">{{ batch.members }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchClassLists, fetchStudentChoices } from '@/api/students';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import SelectField from '@/components/form/SelectField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';

/**
 * Class lists (decision 92): the year's sections with how many students have a roll number, a
 * house and their choices, and the year's batches with their members. Each opens its own page.
 */
export default {
    name: 'ClassListsPage',
    components: { EmptyState, ErrorState, LoadingState, PageHeader, SelectField },
    data() {
        return { year: null, years: [], lists: null, loading: true, error: null };
    },
    computed: {
        yearOptions() {
            return this.years.map((y) => ({ value: y.id, label: y.is_current ? this.$t('sections.currentYear', { name: y.name }) : y.name }));
        },
    },
    created() {
        this.load(null);
    },
    methods: {
        async load(year) {
            this.loading = true;
            this.error = null;
            try {
                const [lists, choices] = await Promise.all([fetchClassLists(year), this.years.length ? null : fetchStudentChoices()]);
                if (choices) this.years = choices.years;
                this.lists = lists;
                this.year = lists?.year.id ?? null;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        done(count, total) {
            return total === 0 ? '—' : this.$t('classLists.done', { count, total });
        },
    },
};
</script>
