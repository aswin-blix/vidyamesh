<template>
    <div>
        <PageHeader :title="$t('setup.title')" :subtitle="$t('setup.intro')" />

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <template v-else>
            <p class="small text-body-secondary mb-3">{{ $t('setup.progress', { done: finished, total: steps.length }) }}</p>

            <ol class="list-unstyled mb-0">
                <li v-for="(step, index) in steps" :key="step.key" class="mb-3">
                    <section class="card" :aria-labelledby="`step-${step.key}`">
                        <div class="card-body">
                            <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                                <div class="me-auto">
                                    <h2 :id="`step-${step.key}`" class="h5 mb-1">{{ $t('setup.stepTitle', { number: index + 1, title: $t(`setup.steps.${step.key}.title`) }) }}</h2>
                                    <span class="badge" :class="badge(step.status)">{{ $t(`setup.statuses.${step.status || 'not_started'}`) }}</span>
                                    <span v-if="step.done_on" class="small text-body-secondary ms-2">{{ $t('setup.doneOn', { date: formatDate(step.done_on) }) }}</span>
                                </div>
                            </div>
                            <p class="text-body-secondary mb-2">{{ $t(`setup.steps.${step.key}.text`) }}</p>

                            <h3 class="h6 mb-1">{{ $t('setup.required') }}</h3>
                            <ul class="list-unstyled mb-2">
                                <li v-for="(met, part) in step.required" :key="part" class="d-flex align-items-center gap-2">
                                    <AppIcon :name="met ? 'check' : 'alert'" :class="met ? 'text-success' : 'text-warning'" />
                                    <span>{{ $t(`setup.parts.${part}`) }}</span>
                                    <span class="visually-hidden">{{ met ? $t('setup.partDone') : $t('setup.partMissing') }}</span>
                                </li>
                            </ul>
                            <template v-if="Object.keys(step.recommended).length">
                                <h3 class="h6 mb-1">{{ $t('setup.recommended') }}</h3>
                                <ul class="list-unstyled mb-2">
                                    <li v-for="(met, part) in step.recommended" :key="part" class="d-flex align-items-center gap-2">
                                        <AppIcon :name="met ? 'check' : 'chevronRight'" :class="met ? 'text-success' : 'text-body-secondary'" />
                                        <span>{{ $t(`setup.parts.${part}`) }}</span>
                                        <span class="visually-hidden">{{ met ? $t('setup.partDone') : $t('setup.partMissing') }}</span>
                                    </li>
                                </ul>
                            </template>
                            <p v-if="step.marks === 'in_progress'" class="small text-body-secondary">{{ $t(`setup.steps.${step.key}.later`) }}</p>
                            <p v-if="step.key === 'legal_entities' && !canSeeEntities" class="small text-body-secondary">{{ $t('setup.steps.legal_entities.groupAdmin') }}</p>

                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <RouterLink v-if="link(step)" :to="{ name: link(step), query: { from: 'setup' } }" class="btn btn-outline-primary btn-sm">{{ $t(`setup.steps.${step.key}.open`) }}</RouterLink>
                                <button v-if="step.can_mark && !isClosed(step) && !(step.marks === 'in_progress' && step.status === 'in_progress')" type="button" class="btn btn-primary btn-sm" :disabled="!step.ready || busy" :aria-label="`${$t('setup.markDone')}: ${$t(`setup.steps.${step.key}.title`)}`" @click="mark(step)">{{ $t('setup.markDone') }}</button>
                                <span v-if="step.can_mark && !step.ready && !isClosed(step)" class="small text-body-secondary align-self-center">{{ $t('setup.notReady') }}</span>
                            </div>
                        </div>
                    </section>
                </li>
            </ol>
        </template>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { completeSetupStep, fetchSetup } from '@/api/setup';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

/** Where each step is done: the settings page it opens. */
const LINKS = { profile: 'school-profile', legal_entities: 'legal-entities', academic_year: 'academic-years' };

/**
 * Settings → Set up your school (decision 82): the setup items of the go-live checklist, one
 * step each. The work is done on the settings pages; here a person marks a step done once its
 * required parts are in, which moves the school's checklist item forward.
 */
export default {
    name: 'SetupPage',
    components: { AppIcon, ErrorState, LoadingState, PageHeader },
    data() {
        return { steps: [], loading: true, error: null, busy: false };
    },
    computed: {
        finished() {
            return this.steps.filter((s) => this.isClosed(s)).length;
        },
        canSeeEntities() {
            return useSessionStore().can('school.legal_entity.view');
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        isClosed(step) {
            return step.status === 'done' || step.status === 'not_needed';
        },
        badge(status) {
            return { done: 'text-bg-success', not_needed: 'text-bg-secondary', in_progress: 'text-bg-info', waiting: 'text-bg-warning' }[status] || 'text-bg-light';
        },
        link(step) {
            const name = LINKS[step.key];
            const permission = this.$router.resolve({ name }).meta.permission;
            return useSessionStore().can(permission) ? name : null;
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.steps = await fetchSetup();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        async mark(step) {
            this.busy = true;
            try {
                const updated = await completeSetupStep(step.key);
                this.steps = this.steps.map((s) => (s.key === step.key ? updated : s));
                notifySuccess(this.$t(updated.status === 'in_progress' ? 'setup.markedInProgress' : 'setup.marked', { title: this.$t(`setup.steps.${step.key}.title`) }));
            } catch (error) {
                notifyError(error.response?.data?.errors?.step?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
