<template>
    <div>
        <PageHeader :title="template ? `${template.name} · ${$t(`documents.languages.${template.language}`)}` : $t('documents.editorTitle')">
            <template v-if="template" #actions>
                <span v-if="template.customised" class="badge text-bg-primary">{{ $t('documents.ownVersion', { version: template.version }) }}</span>
                <span v-else-if="template.has_default" class="badge text-bg-light border">{{ $t('documents.default') }}</span>
                <span v-else class="badge text-bg-light border">{{ $t('documents.none') }}</span>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />

        <div v-else-if="form" class="row g-4">
            <div class="col-xl-7">
                <form id="template-form" novalidate @submit.prevent="publish">
                    <FormErrors :errors="formErrors" />
                    <TextField v-model="form.name" :label="$t('documents.form.name')" :maxlength="120" :error="formErrors.name" :disabled="!canEdit" required />

                    <div class="row g-2">
                        <div class="col-sm-4">
                            <SelectField v-model="form.paper.size" :label="$t('documents.form.size')" :options="sizeOptions" :error="formErrors['paper.size']" :disabled="!canEdit" />
                        </div>
                        <div class="col-sm-4">
                            <SelectField v-model="form.paper.orientation" :label="$t('documents.form.orientation')" :options="orientationOptions" :error="formErrors['paper.orientation']" :disabled="!canEdit" />
                        </div>
                        <div class="col-sm-4">
                            <TextField v-model.number="form.paper.margin_mm" type="number" :label="$t('documents.form.margin')" :error="formErrors['paper.margin_mm']" :disabled="!canEdit" />
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="template-html" class="form-label">{{ $t('documents.form.html') }}<span class="text-danger" aria-hidden="true"> *</span></label>
                        <textarea
                            id="template-html"
                            v-model="form.html"
                            class="form-control font-monospace small"
                            :class="{ 'is-invalid': formErrors.html }"
                            rows="18"
                            spellcheck="false"
                            :readonly="!canEdit"
                            aria-describedby="template-html-hint"
                            :aria-invalid="formErrors.html ? 'true' : null"
                        />
                        <div v-if="formErrors.html" class="invalid-feedback">{{ formErrors.html }}</div>
                        <div id="template-html-hint" class="form-text">{{ $t('documents.form.htmlHint') }}</div>
                    </div>

                    <div class="mb-3">
                        <label for="template-css" class="form-label">{{ $t('documents.form.css') }}</label>
                        <textarea id="template-css" v-model="form.css" class="form-control font-monospace small" rows="6" spellcheck="false" :readonly="!canEdit" />
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button v-can="'documents.template.edit'" type="button" class="btn btn-outline-primary" :disabled="busy" @click="preview">
                            {{ $t('documents.preview') }}
                        </button>
                        <button v-can="'documents.template.edit'" type="submit" class="btn btn-primary" :disabled="busy">
                            {{ $t('documents.publish') }}
                        </button>
                        <button v-if="template.customised && template.has_default" v-can="'documents.template.edit'" type="button" class="btn btn-outline-danger ms-auto" :disabled="busy" @click="reset">
                            {{ $t('documents.reset') }}
                        </button>
                    </div>
                </form>

                <div v-if="previewUrl" class="mt-4">
                    <h2 class="h6">{{ $t('documents.previewTitle') }}</h2>
                    <iframe :src="previewUrl" class="w-100 border rounded" style="height: 70vh" :title="$t('documents.previewTitle')" />
                </div>
            </div>

            <div class="col-xl-5">
                <h2 class="h6">{{ $t('documents.fieldsTitle') }}</h2>
                <p class="small text-body-secondary">{{ $t('documents.fieldsIntro') }}</p>
                <div class="table-responsive mb-4">
                    <table class="table table-sm small align-middle">
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('documents.columns.field') }}</th>
                                <th scope="col">{{ $t('documents.columns.sample') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="field in template.fields" :key="field.path">
                                <td>
                                    <code>{{ placeholder(field) }}</code>
                                    <span class="d-block text-body-secondary">{{ field.label }}</span>
                                </td>
                                <td class="text-break">{{ sampleText(field.sample) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h2 class="h6">{{ $t('documents.filtersTitle') }}</h2>
                <ul class="small list-unstyled">
                    <li v-for="filter in filters" :key="filter" class="mb-1"><code>{{ filterExample(filter) }}</code> — {{ $t(`documents.filters.${filter}`) }}</li>
                </ul>

                <template v-if="template.history.length">
                    <h2 class="h6 mt-4">{{ $t('documents.historyTitle') }}</h2>
                    <ul class="small list-unstyled">
                        <li v-for="entry in template.history" :key="entry.version">
                            {{ $t('documents.historyEntry', { version: entry.version, name: entry.name, date: formatDate(entry.created_at) }) }}
                            <span v-if="entry.active" class="badge text-bg-primary ms-1">{{ $t('documents.inUse') }}</span>
                        </li>
                    </ul>
                </template>
            </div>
        </div>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import {
    fetchDocumentTemplate, previewDocumentTemplate, publishDocumentTemplate, resetDocumentTemplate,
} from '@/api/documents';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { notifyError, notifySuccess } from '@/utils/notify';

const FILTERS = ['inr', 'words', 'date', 'mask_aadhaar', 'qr', 'image', 'upper'];

/** One document's layout in one language: its HTML and styles, previewed with sample data before publishing. */
export default {
    name: 'DocumentTemplateEditor',
    components: { ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    props: {
        typeKey: { type: String, required: true },
        language: { type: String, required: true },
    },
    data() {
        return {
            template: null,
            form: null,
            loading: true,
            error: null,
            formErrors: {},
            busy: false,
            previewUrl: null,
            filters: FILTERS,
        };
    },
    computed: {
        canEdit() {
            return useSessionStore().can('documents.template.edit');
        },
        sizeOptions() {
            return ['A4', 'A5', 'Letter', 'Legal'].map((size) => ({ value: size, label: size }));
        },
        orientationOptions() {
            return ['portrait', 'landscape'].map((o) => ({ value: o, label: this.$t(`documents.orientations.${o}`) }));
        },
    },
    created() {
        this.load();
    },
    beforeUnmount() {
        this.clearPreview();
    },
    methods: {
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.show(await fetchDocumentTemplate(this.typeKey, this.language));
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },

        show(template) {
            this.template = template;
            this.form = {
                name: template.template_name,
                html: template.html,
                css: template.css ?? '',
                paper: { ...template.paper },
            };
            this.formErrors = {};
        },

        layout() {
            return { name: this.form.name, html: this.form.html, css: this.form.css || null, paper: this.form.paper };
        },

        fail(error) {
            this.formErrors = Object.fromEntries(Object.entries(error.response?.data?.errors ?? {}).map(([k, v]) => [k, v[0]]));
            if (!Object.keys(this.formErrors).length) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            }
        },

        async preview() {
            this.busy = true;
            this.formErrors = {};
            try {
                const pdf = await previewDocumentTemplate(this.typeKey, this.language, this.layout());
                this.clearPreview();
                this.previewUrl = URL.createObjectURL(pdf);
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },

        async publish() {
            this.busy = true;
            this.formErrors = {};
            try {
                this.show(await publishDocumentTemplate(this.typeKey, this.language, this.layout()));
                notifySuccess(this.$t('documents.published', { version: this.template.version }));
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },

        async reset() {
            const confirmed = await confirmAction({
                title: this.$t('documents.resetTitle'),
                message: this.$t('documents.resetMessage'),
                confirmLabel: this.$t('documents.reset'),
                danger: true,
            });
            if (!confirmed) return;

            this.busy = true;
            try {
                this.show(await resetDocumentTemplate(this.typeKey, this.language));
                notifySuccess(this.$t('documents.resetDone'));
            } catch (error) {
                this.fail(error);
            } finally {
                this.busy = false;
            }
        },

        clearPreview() {
            if (this.previewUrl) {
                URL.revokeObjectURL(this.previewUrl);
                this.previewUrl = null;
            }
        },

        placeholder(field) {
            return Array.isArray(field.sample) ? `{% for item in ${field.path} %}…{% endfor %}` : `{{ ${field.path} }}`;
        },

        sampleText(sample) {
            if (sample === null || sample === undefined) return '—';
            return typeof sample === 'object' ? JSON.stringify(sample) : String(sample);
        },

        filterExample(filter) {
            return {
                inr: '{{ amount|inr }}',
                words: "{{ amount|words('hi') }}",
                date: '{{ document.date|date }}',
                mask_aadhaar: '{{ aadhaar|mask_aadhaar }}',
                qr: '{{ document.verification_url|qr(90) }}',
                image: '{{ photo|image(120) }}',
                upper: '{{ name|upper }}',
            }[filter];
        },

        formatDate(iso) {
            return new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Kolkata' }).format(new Date(iso));
        },
    },
};
</script>
