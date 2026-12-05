<template>
    <div>
        <PageHeader :title="$t('documents.title')" :subtitle="$t('documents.intro')" />

        <LoadingState v-if="loading" :rows="3" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <EmptyState v-else-if="!types.length" icon="file" :title="$t('documents.noTypes')" />

        <div v-else class="table-responsive">
            <table class="table align-middle">
                <caption class="visually-hidden">{{ $t('documents.tableCaption') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ $t('documents.columns.document') }}</th>
                        <th v-for="language in languages" :key="language" scope="col">{{ $t(`documents.languages.${language}`) }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="type in types" :key="type.key">
                        <th scope="row" class="fw-normal">
                            {{ type.name }}
                            <code class="d-block small">{{ type.key }}</code>
                        </th>
                        <td v-for="entry in type.languages" :key="entry.language">
                            <template v-if="entry.customised || entry.has_default">
                                <router-link
                                    class="btn btn-outline-primary btn-sm me-2"
                                    :to="{ name: 'document-template', params: { key: type.key, language: entry.language } }"
                                    :aria-label="`${$t('documents.open')}: ${type.name}, ${$t(`documents.languages.${entry.language}`)}`"
                                >
                                    {{ $t('documents.open') }}
                                </router-link>
                                <span v-if="entry.customised" class="badge text-bg-primary">{{ $t('documents.ownVersion', { version: entry.version }) }}</span>
                                <span v-else class="badge text-bg-light border">{{ $t('documents.default') }}</span>
                            </template>
                            <template v-else>
                                <router-link
                                    v-can="'documents.template.edit'"
                                    class="btn btn-outline-secondary btn-sm me-2"
                                    :to="{ name: 'document-template', params: { key: type.key, language: entry.language } }"
                                    :aria-label="`${$t('documents.create')}: ${type.name}, ${$t(`documents.languages.${entry.language}`)}`"
                                >
                                    {{ $t('documents.create') }}
                                </router-link>
                                <small class="text-body-secondary">{{ $t('documents.none') }}</small>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchDocumentTemplates } from '@/api/documents';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';

/** Settings → Document templates: each document the school prints, in each language (decision 71). */
export default {
    name: 'DocumentTemplatesPage',
    components: { EmptyState, ErrorState, LoadingState, PageHeader },
    data() {
        return { types: [], loading: true, error: null, languages: ['en', 'ta', 'hi'] };
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.types = await fetchDocumentTemplates();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>
