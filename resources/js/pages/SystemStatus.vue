<template>
    <main class="container py-5" style="max-width: 720px">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
            <div>
                <h1 class="h3 mb-1">{{ $t('status.title') }}</h1>
                <p class="text-body-secondary mb-0">{{ $t('status.intro') }}</p>
            </div>
            <div>
                <label for="locale" class="form-label small mb-1">{{ $t('common.language') }}</label>
                <select id="locale" class="form-select form-select-sm" :value="$i18n.locale" @change="changeLocale">
                    <option v-for="locale in locales" :key="locale.code" :value="locale.code">
                        {{ locale.name }}
                    </option>
                </select>
            </div>
        </div>

        <div v-if="loading" class="text-body-secondary" role="status">
            <span class="spinner-border spinner-border-sm me-2" aria-hidden="true" />
            {{ $t('common.loading') }}
        </div>

        <div v-else-if="unreachable" class="alert alert-danger" role="alert">
            <p class="mb-3">{{ $t('status.unreachable') }}</p>
            <button type="button" class="btn btn-outline-danger btn-sm" @click="load">
                {{ $t('common.retry') }}
            </button>
        </div>

        <template v-else>
            <div class="alert" :class="report.status === 'ok' ? 'alert-success' : 'alert-warning'" role="status">
                {{ $t(`status.overall.${report.status}`) }}
            </div>

            <table class="table align-middle">
                <thead>
                    <tr>
                        <th scope="col">{{ $t('status.service') }}</th>
                        <th scope="col">{{ $t('status.state') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(state, name) in report.checks" :key="name">
                        <td>{{ $te(`status.services.${name}`) ? $t(`status.services.${name}`) : name }}</td>
                        <td>
                            <span class="badge" :class="state === 'ok' ? 'text-bg-success' : 'text-bg-danger'">
                                {{ $t(`status.states.${state}`) }}
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div class="d-flex justify-content-between align-items-center">
                <small class="text-body-secondary">{{ $t('status.checkedAt', { time: checkedAt }) }}</small>
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="load">
                    {{ $t('common.retry') }}
                </button>
            </div>
        </template>
    </main>
</template>

<script>
import { fetchHealth } from '@/api/system';
import { SUPPORTED_LOCALES, setLocale } from '@/i18n';

export default {
    name: 'SystemStatus',

    data() {
        return {
            loading: true,
            unreachable: false,
            report: null,
            locales: SUPPORTED_LOCALES,
        };
    },

    computed: {
        checkedAt() {
            // Times are stored in UTC and shown in Indian Standard Time.
            return new Intl.DateTimeFormat('en-IN', {
                dateStyle: 'medium',
                timeStyle: 'medium',
                timeZone: 'Asia/Kolkata',
            }).format(new Date(this.report.time));
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            this.loading = true;
            this.unreachable = false;

            try {
                this.report = await fetchHealth();
            } catch (error) {
                console.error(error);
                this.unreachable = true;
            } finally {
                this.loading = false;
            }
        },

        changeLocale(event) {
            setLocale(event.target.value);
        },
    },
};
</script>
