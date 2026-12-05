<template>
    <main class="container py-5" style="max-width: 640px">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
            <div>
                <h1 class="h3 mb-1">{{ $t('verify.title') }}</h1>
                <p class="text-body-secondary mb-0">{{ $t('verify.intro') }}</p>
            </div>
            <div>
                <label for="verify-locale" class="form-label small mb-1">{{ $t('common.language') }}</label>
                <select id="verify-locale" class="form-select form-select-sm" :value="$i18n.locale" @change="changeLocale">
                    <option v-for="locale in locales" :key="locale.code" :value="locale.code">{{ locale.name }}</option>
                </select>
            </div>
        </div>

        <div v-if="loading" class="text-body-secondary" role="status">
            <span class="spinner-border spinner-border-sm me-2" aria-hidden="true" />
            {{ $t('common.loading') }}
        </div>

        <div v-else-if="notFound" class="alert alert-danger" role="alert">
            <h2 class="h5">{{ $t('verify.notFoundTitle') }}</h2>
            <p class="mb-0">{{ $t('verify.notFound') }}</p>
        </div>

        <div v-else-if="failed" class="alert alert-warning" role="alert">
            <p class="mb-3">{{ $t(tooMany ? 'verify.tooMany' : 'errors.network') }}</p>
            <button type="button" class="btn btn-outline-secondary btn-sm" @click="load">{{ $t('common.retry') }}</button>
        </div>

        <template v-else>
            <div class="alert" :class="result.status === 'genuine' ? 'alert-success' : 'alert-danger'" role="status">
                <h2 class="h5 mb-1">{{ $t(`verify.status.${result.status}`) }}</h2>
                <p class="mb-0">
                    {{ result.status === 'genuine' ? $t('verify.genuine', { school: result.school }) : $t('verify.cancelled', { school: result.school, date: formatDate(result.cancelled_on) }) }}
                </p>
            </div>

            <dl class="row mb-0">
                <dt v-if="result.type_name" class="col-sm-4">{{ $t('verify.document') }}</dt>
                <dd v-if="result.type_name" class="col-sm-8">{{ result.type_name }}</dd>
                <dt class="col-sm-4">{{ $t('verify.number') }}</dt>
                <dd class="col-sm-8">{{ result.number }}</dd>
                <dt class="col-sm-4">{{ $t('verify.issuedTo') }}</dt>
                <dd class="col-sm-8">{{ result.holder_name }}</dd>
                <dt class="col-sm-4">{{ $t('verify.issuedOn') }}</dt>
                <dd class="col-sm-8">{{ formatDate(result.issued_on) }}</dd>
            </dl>
            <p class="small text-body-secondary mt-3 mb-0">{{ $t('verify.compare') }}</p>
        </template>
    </main>
</template>

<script>
import { verifyDocument } from '@/api/documents';
import { SUPPORTED_LOCALES, setLocale } from '@/i18n';

/** The page a document's QR code opens: is this document genuine? Needs no sign-in (decision 71). */
export default {
    name: 'VerifyDocument',
    props: {
        code: { type: String, required: true },
    },
    data() {
        return { loading: true, notFound: false, failed: false, tooMany: false, result: null, locales: SUPPORTED_LOCALES };
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.loading = true;
            this.notFound = false;
            this.failed = false;
            this.tooMany = false;
            try {
                this.result = await verifyDocument(this.code);
            } catch (error) {
                const status = error.response?.status;
                this.notFound = status === 404;
                this.tooMany = status === 429;
                this.failed = !this.notFound;
            } finally {
                this.loading = false;
            }
        },

        /** Dates on documents are date-only: shown as on paper, DD/MM/YYYY. */
        formatDate(value) {
            if (!value) return '';
            const [year, month, day] = value.split('-');
            return `${day}/${month}/${year}`;
        },

        changeLocale(event) {
            setLocale(event.target.value);
        },
    },
};
</script>
