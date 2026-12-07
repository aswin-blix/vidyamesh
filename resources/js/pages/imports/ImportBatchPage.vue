<template>
    <div>
        <PageHeader :title="batch ? batch.file_name : $t('imports.batchTitle')" :subtitle="importer?.label" />

        <LoadingState v-if="!batch && !error" :rows="5" />
        <ErrorState v-else-if="!batch" :message="error" @retry="load" />
        <template v-else>
            <ol class="vm-steps list-unstyled d-flex flex-wrap gap-3 mb-4 small">
                <li v-for="(step, index) in steps" :key="step" :class="index <= stepIndex ? 'fw-semibold' : 'text-body-secondary'" :aria-current="index === stepIndex ? 'step' : undefined">
                    {{ index + 1 }}. {{ $t(`imports.steps.${step}`) }}
                </li>
            </ol>

            <div v-if="working" class="d-flex align-items-center gap-2" role="status">
                <span class="spinner-border spinner-border-sm" aria-hidden="true" />
                {{ $t(`imports.working.${batch.status}`, { count: batch.counts.total }) }}
            </div>

            <section v-else-if="batch.status === 'mapping' || remapping" aria-labelledby="import-mapping">
                <h2 id="import-mapping" class="h5">{{ $t('imports.mapping.title') }}</h2>
                <p class="small text-body-secondary">{{ $t('imports.mapping.help', { count: batch.counts.total }) }}</p>
                <FormErrors :errors="errors" />
                <table class="table vm-table align-middle">
                    <caption class="visually-hidden">{{ $t('imports.mapping.title') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('imports.mapping.inFile') }}</th>
                            <th scope="col">{{ $t('imports.mapping.means') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(header, index) in batch.headers" :key="index">
                            <th scope="row" class="fw-normal">{{ header || $t('imports.mapping.noHeader', { number: index + 1 }) }}</th>
                            <td>
                                <label :for="`map-${index}`" class="visually-hidden">{{ $t('imports.mapping.meansOf', { header }) }}</label>
                                <select :id="`map-${index}`" v-model="mapping[index]" class="form-select">
                                    <option value="">{{ $t('imports.mapping.leaveOut') }}</option>
                                    <option v-for="column in importer?.columns ?? []" :key="column.key" :value="column.key">{{ column.label }}{{ column.required ? ' *' : '' }}</option>
                                </select>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="missing.length" class="small text-danger">{{ $t('imports.mapping.missing', { columns: missing.join(', ') }) }}</p>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-primary" :disabled="busy || missing.length > 0" @click="saveMapping">{{ $t('imports.mapping.check') }}</button>
                    <button v-if="remapping" type="button" class="btn btn-outline-secondary" @click="remapping = false">{{ $t('common.cancel') }}</button>
                </div>
            </section>

            <template v-else>
                <div class="row g-3 mb-3">
                    <div v-for="item in counters" :key="item.key" class="col-6 col-md-3">
                        <div class="border rounded p-3 h-100">
                            <div class="h4 mb-0">{{ item.value }}</div>
                            <div class="small text-body-secondary">{{ $t(`imports.counts.${item.key}`) }}</div>
                        </div>
                    </div>
                </div>

                <p v-if="batch.status === 'failed'" class="alert alert-danger">{{ $t('imports.failed', { reason: batch.failure || '—' }) }}</p>
                <p v-if="batch.status === 'rolled_back'" class="alert alert-secondary">{{ $t('imports.rolledBackOn', { date: formatDateTime(batch.rolled_back_at) }) }}</p>
                <p v-if="batch.status === 'completed'" class="alert alert-success">{{ $t('imports.completedOn', { count: batch.counts.imported, date: formatDateTime(batch.completed_at) }) }}</p>

                <section v-if="batch.status === 'checked'" class="card mb-3" aria-labelledby="import-confirm">
                    <div class="card-body">
                        <h2 id="import-confirm" class="h5">{{ $t('imports.confirm.title') }}</h2>
                        <p>{{ $t('imports.confirm.line', { count: importable, errors: batch.counts.error }) }}</p>
                        <div v-if="batch.totals" class="mb-3">
                            <p class="mb-1 fw-semibold">{{ $t('imports.confirm.totals') }}</p>
                            <ul class="mb-2">
                                <li v-for="(amount, key) in batch.totals" :key="key">{{ columnLabel(key) }}: {{ formatInr(amount) }}</li>
                            </ul>
                            <div class="form-check">
                                <input id="import-totals" v-model="totalsConfirmed" class="form-check-input" type="checkbox">
                                <label for="import-totals" class="form-check-label">{{ $t('imports.confirm.totalsAgree') }}</label>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-primary" :disabled="busy || !importable || (!!batch.totals && !totalsConfirmed)" @click="run">{{ $t('imports.confirm.run', { count: importable }) }}</button>
                            <button type="button" class="btn btn-outline-secondary" @click="remap">{{ $t('imports.confirm.changeColumns') }}</button>
                        </div>
                    </div>
                </section>

                <div class="d-flex flex-wrap gap-2 mb-3">
                    <button v-if="batch.counts.error || batch.counts.failed" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="errorFile">{{ $t('imports.errorFile') }}</button>
                    <button v-if="batch.status === 'completed'" type="button" class="btn btn-outline-danger" :disabled="busy" @click="rollBack">{{ $t('imports.rollBack') }}</button>
                    <router-link :to="{ name: 'imports' }" class="btn btn-link">{{ $t('imports.back') }}</router-link>
                </div>

                <section v-if="rows.length" aria-labelledby="import-rows">
                    <h2 id="import-rows" class="h5">{{ $t('imports.rowsTitle') }}</h2>
                    <table class="table vm-table">
                        <caption class="visually-hidden">{{ $t('imports.rowsTitle') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="text-end">{{ $t('imports.row') }}</th>
                                <th scope="col">{{ $t('imports.status') }}</th>
                                <th scope="col">{{ $t('imports.whatToFix') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in rows" :key="row.row_no">
                                <td class="text-end">{{ row.row_no }}</td>
                                <td><span class="badge" :class="row.status === 'warning' ? 'text-bg-warning' : 'text-bg-danger'">{{ $t(`imports.rowStatuses.${row.status}`) }}</span></td>
                                <td>
                                    <span v-for="(message, key) in row.errors ?? {}" :key="key" class="d-block small">{{ key === 'row' ? '' : `${columnLabel(key)}: ` }}{{ message }}</span>
                                    <span v-for="(message, i) in row.warnings ?? []" :key="`w${i}`" class="d-block small">{{ message }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <nav v-if="meta.last_page > 1" class="d-flex gap-2 align-items-center" :aria-label="$t('imports.rowsTitle')">
                        <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="page <= 1" @click="load(page - 1)">{{ $t('imports.previous') }}</button>
                        <span class="small">{{ $t('imports.pageOf', { page, pages: meta.last_page }) }}</span>
                        <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="page >= meta.last_page" @click="load(page + 1)">{{ $t('imports.next') }}</button>
                    </nav>
                </section>
            </template>
        </template>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { downloadImportErrors, fetchImport, fetchImporters, mapImport, rollBackImport, runImport } from '@/api/imports';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { confirmAction } from '@/utils/confirm';
import { saveDownload } from '@/utils/download';
import { formatDateTime, formatInr } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import { WORKING } from './imports';

const STEPS = ['upload', 'columns', 'check', 'import'];

/**
 * One import (decisions 84, 104), at whatever step it stands: matching the file's columns, the
 * dry run's counts and rows to fix, the run, and its rollback. While the server reads, checks or
 * imports, the page asks again every two seconds.
 */
export default {
    name: 'ImportBatchPage',
    components: { ErrorState, FormErrors, LoadingState, PageHeader },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return { batch: null, importers: [], rows: [], meta: {}, page: 1, mapping: {}, remapping: false, totalsConfirmed: false, errors: {}, error: null, busy: false, timer: null };
    },
    computed: {
        importer() {
            return this.importers.find((i) => i.key === this.batch?.importer) ?? null;
        },
        working() {
            return WORKING.includes(this.batch?.status);
        },
        steps() {
            return STEPS;
        },
        stepIndex() {
            const at = { reading: 0, mapping: 1, checking: 2, checked: 2, running: 3, completed: 3, failed: 3, rolled_back: 3 };
            return this.remapping ? 1 : (at[this.batch?.status] ?? 0);
        },
        missing() {
            const chosen = Object.values(this.mapping);
            return (this.importer?.columns ?? []).filter((c) => c.required && !chosen.includes(c.key)).map((c) => c.label);
        },
        importable() {
            return (this.batch?.counts.ok ?? 0) + (this.batch?.counts.warning ?? 0);
        },
        counters() {
            const c = this.batch.counts;
            if (['completed', 'rolled_back', 'failed'].includes(this.batch.status)) {
                return [{ key: 'total', value: c.total }, { key: 'imported', value: c.imported }, { key: 'error', value: c.error }, { key: 'failed', value: c.failed }];
            }
            return [{ key: 'total', value: c.total }, { key: 'ok', value: c.ok }, { key: 'warning', value: c.warning }, { key: 'error', value: c.error }];
        },
    },
    created() {
        this.start();
    },
    beforeUnmount() {
        clearTimeout(this.timer);
    },
    methods: {
        formatDateTime,
        formatInr,
        columnLabel(key) {
            return this.importer?.columns.find((c) => c.key === key)?.label ?? key;
        },
        async start() {
            try {
                this.importers = await fetchImporters();
            } catch {
                // The page still shows the batch; column names fall back to their keys.
            }
            await this.load();
        },
        async load(page = this.page) {
            clearTimeout(this.timer);
            this.error = null;
            try {
                const result = await fetchImport(this.id, page);
                this.batch = result.data;
                this.rows = result.rows;
                this.meta = result.meta;
                this.page = page;
                if (this.batch.status === 'mapping' || this.remapping) this.fillMapping();
                if (this.working) this.timer = setTimeout(() => this.load(), 2000);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        fillMapping() {
            const saved = this.batch.mapping ?? {};
            this.mapping = Object.fromEntries(this.batch.headers.map((_, index) => [index, saved[index] ?? '']));
        },
        remap() {
            this.remapping = true;
            this.fillMapping();
        },
        async saveMapping() {
            this.busy = true;
            this.errors = {};
            try {
                const mapping = Object.fromEntries(Object.entries(this.mapping).map(([k, v]) => [k, v || null]));
                this.batch = await mapImport(this.id, mapping);
                this.remapping = false;
                await this.load(1);
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([k, m]) => [k, m[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
        async run() {
            this.busy = true;
            try {
                this.batch = await runImport(this.id, this.totalsConfirmed);
                await this.load(1);
                if (this.batch.status === 'completed') notifySuccess(this.$t('imports.done', { count: this.batch.counts.imported }));
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async rollBack() {
            const sure = await confirmAction({
                title: this.$t('imports.rollBackTitle'),
                message: this.$t('imports.rollBackHelp', { count: this.batch.counts.imported }),
                confirmLabel: this.$t('imports.rollBack'),
                danger: true,
            });
            if (!sure) return;
            this.busy = true;
            try {
                this.batch = await rollBackImport(this.id);
                notifySuccess(this.$t('imports.rolledBack', { count: this.batch.counts.imported }));
                await this.load(1);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async errorFile() {
            this.busy = true;
            try {
                saveDownload(await downloadImportErrors(this.id), 'rows-to-fix.xlsx');
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
