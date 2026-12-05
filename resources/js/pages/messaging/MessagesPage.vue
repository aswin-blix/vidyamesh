<template>
    <div>
        <PageHeader :title="$t('messaging.title')" :subtitle="$t('messaging.intro')" />

        <AppTabs v-model="tab" :tabs="tabs">
            <template #log>
                <DataTable
                    :columns="logColumns"
                    :rows="messages"
                    :total="total"
                    :page="page"
                    :per-page="perPage"
                    :loading="loading"
                    :error="error"
                    :caption="$t('messaging.tabs.log')"
                    storage-key="messaging.log"
                    @update:page="(p) => { page = p; loadLog(); }"
                    @retry="loadLog"
                >
                    <template #filters>
                        <div class="d-flex flex-wrap gap-2">
                            <input v-model.trim="filters.search" type="search" class="form-control form-control-sm w-auto" :placeholder="$t('messaging.searchPerson')" :aria-label="$t('messaging.searchPerson')" @input="searchSoon">
                            <select v-model="filters.channel" class="form-select form-select-sm w-auto" :aria-label="$t('messaging.columns.channel')" @change="reloadLog">
                                <option value="">{{ $t('messaging.allChannels') }}</option>
                                <option v-for="c in allChannels" :key="c" :value="c">{{ $t(`notifications.channels.${c}`) }}</option>
                            </select>
                            <select v-model="filters.status" class="form-select form-select-sm w-auto" :aria-label="$t('messaging.columns.status')" @change="reloadLog">
                                <option value="">{{ $t('messaging.allStatuses') }}</option>
                                <option v-for="s in statuses" :key="s" :value="s">{{ $t(`messaging.status.${s}`) }}</option>
                            </select>
                        </div>
                    </template>
                    <template #cell-created_at="{ value }"><span class="text-nowrap">{{ formatDateTime(value) }}</span></template>
                    <template #cell-recipient="{ row }">
                        {{ row.recipient }}
                        <small v-if="row.to" class="d-block text-body-secondary">{{ row.to }}</small>
                    </template>
                    <template #cell-channel="{ row }">
                        {{ $t(`notifications.channels.${row.channel}`) }}
                        <small v-if="row.is_fallback" class="d-block text-body-secondary">{{ $t('messaging.fallback') }}</small>
                    </template>
                    <template #cell-message="{ row }">
                        <span v-if="row.subject" class="fw-semibold d-block">{{ row.subject }}</span>
                        <span class="vm-clamp">{{ row.body || '—' }}</span>
                    </template>
                    <template #cell-status="{ row }">
                        <span class="badge" :class="statusClass(row.status)">{{ $t(`messaging.status.${row.status}`) }}</span>
                        <small v-if="row.reason" class="d-block text-body-secondary">{{ reasonText(row.reason) }}</small>
                    </template>
                    <template #cell-cost="{ value }"><span class="text-nowrap">{{ Number(value) > 0 ? formatInr(value) : '—' }}</span></template>
                    <template #empty><EmptyState icon="inbox" :title="$t('messaging.emptyLog')" /></template>
                </DataTable>
            </template>

            <template #templates>
                <LoadingState v-if="templatesLoading" />
                <ErrorState v-else-if="templatesError" :message="templatesError" @retry="loadTemplates" />
                <div v-else class="list-group">
                    <div v-for="t in templates" :key="t.key" class="list-group-item d-flex justify-content-between align-items-center gap-3">
                        <div>
                            <div class="fw-semibold">{{ t.name }}</div>
                            <small class="text-body-secondary">
                                {{ $t(`notifications.categories.${t.category}`) }} ·
                                {{ t.channels.map((c) => $t(`notifications.channels.${c}`)).join(', ') }}
                            </small>
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm text-nowrap" :aria-label="`${$t('messaging.editWording')}: ${t.name}`" @click="openTemplate(t)">
                            {{ can('messaging.template.edit') ? $t('messaging.editWording') : $t('messaging.viewWording') }}
                        </button>
                    </div>
                </div>
            </template>

            <template #wallets>
                <LoadingState v-if="walletsLoading" />
                <ErrorState v-else-if="walletsError" :message="walletsError" @retry="loadWallets" />
                <template v-else>
                    <p class="small text-body-secondary">{{ $t('messaging.wallets.help') }}</p>
                    <div v-if="wallets.length" class="row g-3 mb-4">
                        <div v-for="w in wallets" :key="w.id" class="col-sm-6 col-lg-4">
                            <div class="card card-body h-100">
                                <div class="text-body-secondary small">
                                    {{ $t(`notifications.channels.${w.channel}`) }} · {{ $t(`messaging.wallets.scope.${w.scope}`) }}
                                </div>
                                <div class="fs-4 fw-semibold">{{ formatInr(w.balance) }}</div>
                                <small class="text-body-secondary">{{ $t('messaging.wallets.price', { price: formatInr(w.price) }) }}</small>
                            </div>
                        </div>
                    </div>
                    <EmptyState v-else icon="inbox" :title="$t('messaging.wallets.none')" :text="$t('messaging.wallets.noneHelp')" />

                    <DataTable
                        v-if="wallets.length"
                        :columns="ledgerColumns"
                        :rows="ledger"
                        :total="ledgerTotal"
                        :page="ledgerPage"
                        :per-page="25"
                        :loading="ledgerLoading"
                        :caption="$t('messaging.wallets.ledger')"
                        storage-key="messaging.ledger"
                        @update:page="(p) => { ledgerPage = p; loadLedger(); }"
                    >
                        <template #cell-created_at="{ value }"><span class="text-nowrap">{{ formatDateTime(value) }}</span></template>
                        <template #cell-kind="{ row }">
                            {{ $t(`messaging.wallets.kinds.${row.kind}`) }}
                            <small v-if="row.note" class="d-block text-body-secondary">{{ row.note }}</small>
                        </template>
                        <template #cell-channel="{ value }">{{ $t(`notifications.channels.${value}`) }}</template>
                        <template #cell-amount="{ value }"><span class="text-nowrap" :class="{ 'text-danger': value.startsWith('-') }">{{ formatInr(value) }}</span></template>
                        <template #cell-balance_after="{ value }"><span class="text-nowrap">{{ formatInr(value) }}</span></template>
                    </DataTable>
                </template>
            </template>
        </AppTabs>

        <AppDrawer :open="editing !== null" :title="editing ? editing.name : ''" @close="editing = null">
            <template v-if="editing">
                <p class="small text-body-secondary">
                    {{ $t('messaging.placeholders') }}
                    <code v-for="v in editing.variables" :key="v" class="me-2" v-text="`{{ ${v} }}`" />
                </p>
                <div class="row g-2">
                    <div class="col-6">
                        <SelectField v-model="choice.channel" :label="$t('messaging.columns.channel')" :options="editing.channels.map((c) => ({ value: c, label: $t(`notifications.channels.${c}`) }))" />
                    </div>
                    <div class="col-6">
                        <SelectField v-model="choice.language" :label="$t('common.language')" :options="languages" />
                    </div>
                </div>
                <form v-if="form" id="template-form" novalidate @submit.prevent="saveTemplate">
                    <p class="small">
                        <span v-if="current.customised" class="badge text-bg-info">{{ $t('messaging.customised', { version: current.version }) }}</span>
                        <span v-else class="badge text-bg-secondary">{{ $t('messaging.defaultText') }}</span>
                    </p>
                    <div v-if="current.needs_approval" class="alert alert-info small">{{ $t('messaging.paidHelp') }}</div>
                    <TextField v-if="hasSubject" v-model="form.subject" :label="$t('messaging.subject')" :maxlength="200" :error="formErrors.subject" :disabled="!canEdit" />
                    <div class="mb-3">
                        <label for="template-body" class="form-label">{{ $t('messaging.body') }}<span class="text-danger" aria-hidden="true"> *</span></label>
                        <textarea
                            id="template-body"
                            v-model="form.body"
                            class="form-control"
                            :class="{ 'is-invalid': formErrors.body }"
                            rows="6"
                            maxlength="2000"
                            required
                            :disabled="!canEdit"
                            :aria-invalid="formErrors.body ? 'true' : null"
                            :aria-describedby="formErrors.body ? 'template-body-error' : null"
                        />
                        <div v-if="formErrors.body" id="template-body-error" class="invalid-feedback">{{ formErrors.body }}</div>
                    </div>
                    <template v-if="current.needs_approval">
                        <TextField
                            v-if="choice.channel === 'whatsapp'"
                            v-model="form.whatsapp_template_name"
                            :label="$t('messaging.whatsappName')"
                            :error="formErrors.whatsapp_template_name"
                            :disabled="!canEdit"
                        />
                        <TextField v-else v-model="form.dlt_template_id" :label="$t('messaging.dltId')" inputmode="numeric" :error="formErrors.dlt_template_id" :disabled="!canEdit" />
                        <SelectField v-model="form.provider_status" :label="$t('messaging.providerStatus')" :options="providerStatuses" :disabled="!canEdit" />
                    </template>
                </form>
            </template>
            <template v-if="canEdit && form" #footer>
                <button type="submit" form="template-form" class="btn btn-primary" :disabled="saving">{{ $t('messaging.save') }}</button>
                <button type="button" class="btn btn-light" @click="editing = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchMessageLog, fetchMessageTemplates, fetchWallets, fetchWalletTransactions, saveMessageTemplate } from '@/api/messaging';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppTabs from '@/components/layout/AppTabs.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { SUPPORTED_LOCALES } from '@/i18n';
import { useSessionStore } from '@/stores/session';
import { formatDateTime, formatInr } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

const STATUS_CLASSES = { delivered: 'text-bg-success', read: 'text-bg-success', sent: 'text-bg-info', queued: 'text-bg-light', held: 'text-bg-warning', skipped: 'text-bg-secondary', failed: 'text-bg-danger' };
const TABS = [
    { key: 'log', permission: 'messaging.log.view' },
    { key: 'templates', permission: 'messaging.template.view' },
    { key: 'wallets', permission: 'messaging.wallet.view' },
];

/** What the school sent, the wording it sends, and the credit paid channels use. */
export default {
    name: 'MessagesPage',
    components: { AppDrawer, AppTabs, DataTable, EmptyState, ErrorState, LoadingState, PageHeader, SelectField, TextField },
    data() {
        const allowed = TABS.filter((t) => useSessionStore().can(t.permission)).map((t) => t.key);
        return {
            allowed,
            tab: allowed.includes(this.$route.query.tab) ? this.$route.query.tab : allowed[0],
            allChannels: ['in_app', 'push', 'email', 'whatsapp', 'sms', 'voice'],
            statuses: Object.keys(STATUS_CLASSES),
            filters: { search: '', channel: '', status: '' },
            messages: [],
            total: 0,
            page: 1,
            perPage: 25,
            loading: false,
            error: null,
            searchTimer: null,
            templates: [],
            templatesLoading: false,
            templatesError: null,
            editing: null,
            choice: { channel: '', language: 'en' },
            form: null,
            formErrors: {},
            saving: false,
            wallets: [],
            walletsLoading: false,
            walletsError: null,
            ledger: [],
            ledgerTotal: 0,
            ledgerPage: 1,
            ledgerLoading: false,
        };
    },
    computed: {
        tabs() {
            return this.allowed.map((key) => ({ key, label: this.$t(`messaging.tabs.${key}`) }));
        },
        logColumns() {
            return [
                { key: 'created_at', label: this.$t('messaging.columns.when'), required: true },
                { key: 'recipient', label: this.$t('messaging.columns.recipient'), required: true },
                { key: 'channel', label: this.$t('messaging.columns.channel') },
                { key: 'message', label: this.$t('messaging.columns.message') },
                { key: 'status', label: this.$t('messaging.columns.status'), required: true },
                { key: 'cost', label: this.$t('messaging.columns.cost'), align: 'end' },
            ];
        },
        ledgerColumns() {
            return [
                { key: 'created_at', label: this.$t('messaging.columns.when'), required: true },
                { key: 'kind', label: this.$t('messaging.wallets.entry'), required: true },
                { key: 'channel', label: this.$t('messaging.columns.channel') },
                { key: 'amount', label: this.$t('messaging.wallets.amount'), align: 'end', required: true },
                { key: 'balance_after', label: this.$t('messaging.wallets.balance'), align: 'end' },
            ];
        },
        languages() {
            return SUPPORTED_LOCALES.map((l) => ({ value: l.code, label: l.name }));
        },
        providerStatuses() {
            return ['draft', 'submitted', 'approved', 'rejected'].map((s) => ({ value: s, label: this.$t(`messaging.providerStatuses.${s}`) }));
        },
        current() {
            return this.editing?.texts.find((t) => t.channel === this.choice.channel && t.language === this.choice.language) ?? null;
        },
        hasSubject() {
            return ['email', 'in_app'].includes(this.choice.channel);
        },
        canEdit() {
            return this.can('messaging.template.edit');
        },
    },
    watch: {
        tab: {
            immediate: true,
            handler(tab) {
                if (tab === 'log' && !this.messages.length) this.loadLog();
                if (tab === 'templates' && !this.templates.length) this.loadTemplates();
                if (tab === 'wallets' && !this.wallets.length) this.loadWallets();
            },
        },
        current: {
            handler(text) {
                this.formErrors = {};
                this.form = text
                    ? {
                          subject: text.subject || '',
                          body: text.body || '',
                          dlt_template_id: text.dlt_template_id || '',
                          whatsapp_template_name: text.whatsapp_template_name || '',
                          provider_status: text.provider_status || 'draft',
                      }
                    : null;
            },
        },
    },
    beforeUnmount() {
        window.clearTimeout(this.searchTimer);
    },
    methods: {
        formatDateTime,
        formatInr,
        can(permission) {
            return useSessionStore().can(permission);
        },
        statusClass(status) {
            return STATUS_CLASSES[status] || 'text-bg-light';
        },
        reasonText(reason) {
            const key = `messaging.reasons.${reason}`;
            return this.$te(key) ? this.$t(key) : reason;
        },

        searchSoon() {
            window.clearTimeout(this.searchTimer);
            this.searchTimer = window.setTimeout(this.reloadLog, 350);
        },
        reloadLog() {
            this.page = 1;
            this.loadLog();
        },
        async loadLog() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchMessageLog({ page: this.page, perPage: this.perPage, ...this.filters });
                this.messages = result.data;
                this.total = result.meta.total;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },

        async loadTemplates() {
            this.templatesLoading = true;
            this.templatesError = null;
            try {
                this.templates = await fetchMessageTemplates();
            } catch (error) {
                this.templatesError = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.templatesLoading = false;
            }
        },
        openTemplate(template) {
            this.editing = template;
            this.choice = { channel: template.channels[0], language: SUPPORTED_LOCALES.some((l) => l.code === this.$i18n.locale) ? this.$i18n.locale : 'en' };
        },
        async saveTemplate() {
            this.saving = true;
            this.formErrors = {};
            const { channel, language } = this.choice;
            const text = { body: this.form.body };
            if (this.hasSubject) text.subject = this.form.subject || null;
            if (this.current.needs_approval) {
                text.provider_status = this.form.provider_status;
                if (channel === 'whatsapp') text.whatsapp_template_name = this.form.whatsapp_template_name || null;
                else text.dlt_template_id = this.form.dlt_template_id || null;
            }
            try {
                const saved = await saveMessageTemplate(this.editing.key, channel, language, text);
                const index = this.editing.texts.findIndex((t) => t.channel === channel && t.language === language);
                this.editing.texts.splice(index, 1, saved);
                notifySuccess(this.$t('messaging.saved'));
            } catch (error) {
                const errors = error.response?.status === 422 ? error.response.data.errors || {} : {};
                this.formErrors = Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
                if (!Object.keys(this.formErrors).some((f) => f in this.form)) notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.saving = false;
            }
        },

        async loadWallets() {
            this.walletsLoading = true;
            this.walletsError = null;
            try {
                this.wallets = await fetchWallets();
                if (this.wallets.length) this.loadLedger();
            } catch (error) {
                this.walletsError = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.walletsLoading = false;
            }
        },
        async loadLedger() {
            this.ledgerLoading = true;
            try {
                const result = await fetchWalletTransactions({ page: this.ledgerPage });
                this.ledger = result.data;
                this.ledgerTotal = result.meta.total;
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.ledgerLoading = false;
            }
        },
    },
};
</script>

<style scoped>
.vm-clamp {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    max-width: 28rem;
}
</style>
