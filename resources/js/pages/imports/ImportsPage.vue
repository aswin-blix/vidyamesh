<template>
    <div>
        <PageHeader :title="$t('imports.title')" :subtitle="$t('imports.intro')" />

        <LoadingState v-if="!importers && !error" :rows="4" />
        <ErrorState v-else-if="!importers" :message="error" @retry="load" />
        <template v-else>
            <EmptyState v-if="!importers.length" icon="upload" :title="$t('imports.noImporters')" />
            <div v-else class="row g-3 mb-4">
                <div v-for="importer in importers" :key="importer.key" class="col-md-6">
                    <section class="card h-100" :aria-labelledby="`importer-${importer.key}`">
                        <div class="card-body">
                            <h2 :id="`importer-${importer.key}`" class="h5">{{ importer.label }}</h2>
                            <p class="small text-body-secondary">{{ $t('imports.columnsLine', { count: importer.columns.length, required: requiredOf(importer) }) }}</p>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="busy" @click="template(importer)">{{ $t('imports.template') }}</button>
                                <button type="button" class="btn btn-primary btn-sm" @click="starting = { importer, files: [], error: null }">{{ $t('imports.start') }}</button>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <h2 class="h5">{{ $t('imports.history') }}</h2>
            <p v-if="!batches.length" class="text-body-secondary">{{ $t('imports.noHistory') }}</p>
            <table v-else class="table vm-table">
                <caption class="visually-hidden">{{ $t('imports.history') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ $t('imports.file') }}</th>
                        <th scope="col">{{ $t('imports.what') }}</th>
                        <th scope="col">{{ $t('imports.status') }}</th>
                        <th scope="col" class="text-end">{{ $t('imports.imported') }}</th>
                        <th scope="col">{{ $t('imports.when') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="batch in batches" :key="batch.id">
                        <td><router-link :to="{ name: 'import', params: { id: batch.id } }">{{ batch.file_name }}</router-link></td>
                        <td>{{ labelOf(batch.importer) }}</td>
                        <td><span class="badge" :class="statusClass(batch.status)">{{ $t(`imports.statuses.${batch.status}`) }}</span></td>
                        <td class="text-end">{{ batch.status === 'completed' || batch.status === 'rolled_back' ? batch.counts.imported : '—' }}</td>
                        <td class="text-nowrap">{{ formatDateTime(batch.created_at) }}</td>
                    </tr>
                </tbody>
            </table>
        </template>

        <AppModal :open="!!starting" :title="starting ? $t('imports.startTitle', { what: starting.importer.label }) : ''" @close="starting = null">
            <template v-if="starting">
                <p class="small text-body-secondary">{{ $t('imports.startHelp') }}</p>
                <FileUploader v-model="starting.files" :label="$t('imports.file')" accept=".xlsx,.csv" :max-bytes="5 * 1024 * 1024" :error="starting.error" />
            </template>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="starting = null">{{ $t('common.cancel') }}</button>
                <button type="button" class="btn btn-primary" :disabled="busy || !starting?.files.length" @click="start">{{ $t('imports.upload') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { uploadFile } from '@/api/files';
import { downloadTemplate, fetchImporters, fetchImports, startImport } from '@/api/imports';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FileUploader from '@/components/form/FileUploader.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { saveDownload } from '@/utils/download';
import { formatDateTime } from '@/utils/format';
import { notifyError } from '@/utils/notify';
import { statusClass } from './imports';

/** Import data (decisions 84, 104): what can be imported, its template, a new import, and the latest imports. */
export default {
    name: 'ImportsPage',
    components: { AppModal, EmptyState, ErrorState, FileUploader, LoadingState, PageHeader },
    data() {
        return { importers: null, batches: [], error: null, busy: false, starting: null };
    },
    created() {
        this.load();
    },
    methods: {
        formatDateTime,
        statusClass,
        requiredOf(importer) {
            return importer.columns.filter((c) => c.required).length;
        },
        labelOf(key) {
            return this.importers?.find((i) => i.key === key)?.label ?? key;
        },
        async load() {
            this.error = null;
            try {
                [this.importers, this.batches] = await Promise.all([fetchImporters(), fetchImports()]);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        async template(importer) {
            this.busy = true;
            try {
                saveDownload(await downloadTemplate(importer.key), `${importer.key}-template.xlsx`);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async start() {
            this.busy = true;
            this.starting.error = null;
            try {
                const stored = await uploadFile('imports.source', this.starting.files[0]);
                const batch = await startImport(this.starting.importer.key, stored.id);
                this.$router.push({ name: 'import', params: { id: batch.id } });
            } catch (error) {
                this.starting.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
