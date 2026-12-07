<template>
    <div>
        <PageHeader :title="$t('modules.title')" :subtitle="$t('modules.intro')" />

        <LoadingState v-if="loading" :rows="4" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <EmptyState v-else-if="!groups.length" icon="grid" :title="$t('modules.none')" />

        <ul v-else class="list-group">
            <li v-for="module in groups" :key="module.key" class="list-group-item py-3">
                <div class="d-flex flex-wrap align-items-start gap-3">
                    <div class="flex-grow-1">
                        <h2 class="h6 mb-1">{{ module.kind === 'core' ? $t(`modules.core.${module.key}`) : name(module.key) }}</h2>
                        <span v-if="module.kind === 'core'" class="badge text-bg-light border">{{ $t('modules.alwaysOn') }}</span>
                        <span v-else-if="module.on" class="badge text-bg-success">{{ $t('modules.on') }}</span>
                        <span v-else-if="module.available" class="badge text-bg-light border">{{ $t('modules.off') }}</span>
                        <span v-else class="badge text-bg-light border text-body-secondary">{{ $t('modules.notInPlan') }}</span>
                        <small v-if="module.on && module.since" class="text-body-secondary ms-2">{{ $t('modules.since', { date: formatDateTime(module.since) }) }}</small>
                        <p v-if="module.requires.length" class="small text-body-secondary mb-0 mt-1">{{ $t('modules.requires', { modules: names(module.requires) }) }}</p>
                        <p v-if="module.works_with.length" class="small text-body-secondary mb-0">{{ $t('modules.worksWith', { modules: names(module.works_with) }) }}</p>
                    </div>
                    <div v-if="module.kind !== 'core'" v-can="'school.module.manage'">
                        <button v-if="module.on" type="button" class="btn btn-outline-danger btn-sm" :disabled="busy" @click="startSwitchOff(module)">
                            {{ $t('modules.switchOff') }}
                        </button>
                        <button v-else-if="module.available" type="button" class="btn btn-primary btn-sm" :disabled="busy" @click="switchOn(module)">
                            {{ $t('modules.switchOn') }}
                        </button>
                    </div>
                </div>

                <ul v-if="partsOf(module.key).length" class="list-unstyled ms-3 mt-3 mb-0 border-start ps-3">
                    <li v-for="part in partsOf(module.key)" :key="part.key" class="d-flex flex-wrap align-items-center gap-3 py-1">
                        <span class="flex-grow-1">
                            {{ name(part.key) }}
                            <small v-if="$te(`modules.about.${part.key}`)" class="d-block text-body-secondary">{{ $t(`modules.about.${part.key}`) }}</small>
                            <small v-if="part.on && part.since" class="d-block text-body-secondary">{{ $t('modules.since', { date: formatDateTime(part.since) }) }}</small>
                        </span>
                        <span v-if="part.on" class="badge text-bg-success">{{ $t('modules.on') }}</span>
                        <span v-else-if="!part.available" class="badge text-bg-light border text-body-secondary">{{ $t('modules.notInPlan') }}</span>
                        <span v-can="'school.module.manage'">
                            <button v-if="part.on" type="button" class="btn btn-outline-danger btn-sm" :disabled="busy" @click="startSwitchOff(part)">
                                {{ $t('modules.switchOff') }}
                            </button>
                            <button v-else-if="part.available" type="button" class="btn btn-outline-primary btn-sm" :disabled="busy || !module.on" @click="switchOn(part)">
                                {{ $t('modules.switchOn') }}
                            </button>
                        </span>
                    </li>
                </ul>
            </li>
        </ul>

        <AppModal :open="!!review" :title="review ? $t('modules.switchOffTitle', { module: name(review.key) }) : ''" @close="review = null">
            <template v-if="review">
                <div v-if="review.needed_by.length" class="alert alert-warning" role="alert">
                    {{ $t('modules.neededBy', { modules: names(review.needed_by) }) }}
                </div>
                <template v-if="review.blocks.length">
                    <p class="fw-semibold mb-1">{{ $t('modules.blocksTitle') }}</p>
                    <ul class="mb-3">
                        <li v-for="(block, index) in review.blocks" :key="`b${index}`">
                            {{ block.message }}
                            <router-link v-if="block.link" :to="block.link" class="ms-1">{{ $t('modules.openList') }}</router-link>
                        </li>
                    </ul>
                </template>
                <template v-if="review.warnings.length">
                    <p class="fw-semibold mb-1">{{ $t('modules.warningsTitle') }}</p>
                    <ul class="mb-3">
                        <li v-for="(warning, index) in review.warnings" :key="`w${index}`">{{ warning.message }}</li>
                    </ul>
                </template>
                <p class="small text-body-secondary">{{ $t('modules.keptNote') }}</p>
                <TextField v-if="canSwitchOff" v-model="reason" :label="$t('modules.reason')" :error="reasonError" required />
            </template>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="review = null">{{ $t('common.cancel') }}</button>
                <button type="button" class="btn btn-danger" :disabled="!canSwitchOff || busy" @click="confirmSwitchOff">{{ $t('modules.switchOff') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchModules, reviewModuleSwitchOff, switchModuleOff, switchModuleOn } from '@/api/modules';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { formatDateTime } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

/**
 * Settings → Modules: the school chooses which modules it uses, among those its plan includes
 * (decision 80). Everything optional starts off. Switching off shows what stands in the way first.
 */
export default {
    name: 'ModulesPage',
    components: { AppModal, EmptyState, ErrorState, LoadingState, PageHeader, TextField },
    data() {
        return { rows: [], loading: true, error: null, busy: false, review: null, reason: '', reasonError: null };
    },
    computed: {
        /**
         * Optional modules, and core modules that have parts a school switches (shown always on,
         * with their parts under them).
         */
        groups() {
            const modules = this.rows.filter((row) => row.kind === 'module');
            const core = [...new Set(this.rows.filter((row) => row.kind === 'part').map((row) => row.module))]
                .filter((key) => !modules.some((m) => m.key === key))
                .map((key) => ({ key, kind: 'core', on: true, available: true, since: null, requires: [], works_with: [] }));
            return [...core, ...modules];
        },
        canSwitchOff() {
            return !!this.review && !this.review.needed_by.length && !this.review.blocks.length;
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDateTime,
        name(key) {
            return this.$t(`plans.features.${key}`);
        },
        names(keys) {
            return keys.map((key) => this.name(key)).join(', ');
        },
        partsOf(key) {
            return this.rows.filter((row) => row.kind === 'part' && row.module === key);
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.rows = await fetchModules();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        /** The menu and permissions change with the modules, so the session is read again. */
        async refresh() {
            await Promise.all([this.load(), useSessionStore().refresh()]);
        },
        async switchOn(row) {
            let withRequirements = false;
            if (row.missing.length) {
                withRequirements = await confirmAction({
                    title: this.$t('modules.switchOnTitle', { module: this.name(row.key) }),
                    message: this.$t('modules.needsToo', { module: this.name(row.key), modules: this.names(row.missing) }),
                    confirmLabel: this.$t('modules.switchOnAll'),
                });
                if (!withRequirements) return;
            }

            this.busy = true;
            try {
                const result = await switchModuleOn(row.key, withRequirements);
                notifySuccess(this.$t('modules.switchedOn', { modules: this.names(result.switched_on.length ? result.switched_on : [row.key]) }));
                await this.refresh();
            } catch (error) {
                notifyError(this.refusal(error));
            } finally {
                this.busy = false;
            }
        },
        async startSwitchOff(row) {
            this.busy = true;
            try {
                this.reason = '';
                this.reasonError = null;
                this.review = await reviewModuleSwitchOff(row.key);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async confirmSwitchOff() {
            this.busy = true;
            this.reasonError = null;
            try {
                await switchModuleOff(this.review.key, this.reason);
                notifySuccess(this.$t('modules.switchedOff', { module: this.name(this.review.key) }));
                this.review = null;
                await this.refresh();
            } catch (error) {
                if (error?.response?.data?.errors?.reason) {
                    this.reasonError = errorMessage(error, 'reason');
                } else {
                    notifyError(this.refusal(error));
                }
            } finally {
                this.busy = false;
            }
        },
        /** A refusal names the modules in the way; their names are in this screen's language. */
        refusal(error) {
            const data = error?.response?.data;
            if (data?.code === 'needs') return this.$t('modules.needs', { modules: this.names(data.modules) });
            if (data?.code === 'needed_by') return this.$t('modules.neededBy', { modules: this.names(data.modules) });

            return errorMessage(error) || this.$t('errors.generic');
        },
    },
};
</script>
