<template>
    <div>
        <PageHeader :title="$t('fees.gateway.title')" :subtitle="$t('fees.gateway.intro')" />

        <LoadingState v-if="loading" :rows="3" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <div v-else class="row g-3">
            <section v-for="entity in entities" :key="entity.id" class="col-lg-6" :aria-labelledby="`gateway-${entity.id}`">
                <div class="card h-100">
                    <div class="card-body">
                        <h2 :id="`gateway-${entity.id}`" class="h6">{{ entity.name }}</h2>
                        <template v-if="entity.account">
                            <p class="mb-2">
                                <span class="badge text-bg-success">{{ $t('fees.gateway.connected') }}</span>
                                <span v-if="entity.account.test_mode" class="badge text-bg-warning ms-1">{{ $t('fees.gateway.testMode') }}</span>
                            </p>
                            <dl class="row small mb-3">
                                <dt class="col-5 fw-normal text-body-secondary">{{ $t('fees.gateway.provider') }}</dt>
                                <dd class="col-7">{{ $t(`fees.gateway.providers.${entity.account.provider}`) }}</dd>
                                <dt class="col-5 fw-normal text-body-secondary">{{ $t('fees.gateway.keyId') }}</dt>
                                <dd class="col-7 font-monospace">{{ entity.account.key_id }}</dd>
                                <dt class="col-5 fw-normal text-body-secondary">{{ $t('fees.gateway.settlesInto') }}</dt>
                                <dd class="col-7">{{ entity.account.settlement_account }}</dd>
                                <dt class="col-5 fw-normal text-body-secondary">{{ $t('fees.gateway.connectedBy') }}</dt>
                                <dd class="col-7">{{ entity.account.connected_by }}, {{ formatDateTime(entity.account.connected_at) }}</dd>
                            </dl>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-outline-primary btn-sm" :aria-label="$t('fees.gateway.replaceOf', { name: entity.name })" @click="start(entity)">{{ $t('fees.gateway.replace') }}</button>
                                <button type="button" class="btn btn-outline-danger btn-sm" :aria-label="$t('fees.gateway.stopOf', { name: entity.name })" @click="stop(entity)">{{ $t('fees.gateway.stop') }}</button>
                            </div>
                        </template>
                        <template v-else>
                            <p class="small text-body-secondary">{{ $t('fees.gateway.notConnected') }}</p>
                            <button type="button" class="btn btn-primary btn-sm" :disabled="!entity.bank_accounts.length" :aria-label="$t('fees.gateway.connectOf', { name: entity.name })" @click="start(entity)">{{ $t('fees.gateway.connect') }}</button>
                            <p v-if="!entity.bank_accounts.length" class="small text-body-secondary mt-2 mb-0">{{ $t('fees.gateway.needsBank') }}</p>
                        </template>
                    </div>
                </div>
            </section>
            <EmptyState v-if="!entities.length" icon="bank" :title="$t('fees.gateway.noEntities')" />
        </div>

        <AppModal :open="connecting !== null" :title="connecting ? $t('fees.gateway.connectTitle', { name: connecting.name }) : ''" @close="connecting = null">
            <form v-if="connecting" id="gateway-form" novalidate autocomplete="off" @submit.prevent="save">
                <p class="small text-body-secondary">{{ $t('fees.gateway.connectHelp') }}</p>
                <FormErrors :errors="errors" />
                <SelectField v-if="providers.length > 1" v-model="form.provider" :label="$t('fees.gateway.provider')" :options="providerOptions" :error="errors.provider" required />
                <TextField v-model="form.key_id" :label="$t('fees.gateway.keyId')" :hint="$t('fees.gateway.keyIdHint')" :error="errors.key_id" :maxlength="100" autocomplete="off" required />
                <TextField v-model="form.key_secret" :label="$t('fees.gateway.keySecret')" type="password" :error="errors.key_secret" :maxlength="200" autocomplete="new-password" required />
                <TextField v-model="form.webhook_secret" :label="$t('fees.gateway.webhookSecret')" :hint="$t('fees.gateway.webhookSecretHint')" type="password" :error="errors.webhook_secret" :maxlength="200" autocomplete="new-password" required />
                <SelectField v-model="form.settlement_bank_account" :label="$t('fees.gateway.settlesInto')" :options="bankOptions" :placeholder="$t('fees.cheques.chooseBank')" :error="errors.settlement_bank_account" required />
                <TextField v-model="form.password" :label="$t('fees.gateway.password')" :hint="$t('fees.gateway.passwordHint')" type="password" autocomplete="current-password" :error="errors.password" required />
            </form>
            <template #footer>
                <button type="submit" form="gateway-form" class="btn btn-primary" :disabled="busy">{{ busy ? $t('fees.gateway.checking') : $t('fees.gateway.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="connecting = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { connectGateway, endGateway, fetchGatewayAccounts } from '@/api/fees';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { confirmAction } from '@/utils/confirm';
import { formatDateTime } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

/**
 * Fees → Online payments (decision 124): each legal entity's own merchant account with the payment
 * gateway, so fee money goes straight to the school. The keys are checked with the gateway before
 * they are kept, and never shown again.
 */
export default {
    name: 'OnlinePaymentsPage',
    components: { AppModal, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return { entities: [], providers: [], loading: true, error: null, busy: false, connecting: null, form: {}, errors: {} };
    },
    computed: {
        providerOptions() {
            return this.providers.map((p) => ({ value: p, label: this.$t(`fees.gateway.providers.${p}`) }));
        },
        bankOptions() {
            return (this.connecting?.bank_accounts ?? []).map((b) => ({ value: b.id, label: b.label }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDateTime,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const answer = await fetchGatewayAccounts();
                this.entities = answer.data;
                this.providers = answer.meta.providers;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        start(entity) {
            this.errors = {};
            this.connecting = entity;
            this.form = {
                provider: this.providers[0], key_id: '', key_secret: '', webhook_secret: '', password: '',
                settlement_bank_account: entity.bank_accounts.length === 1 ? entity.bank_accounts[0].id : '',
            };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            try {
                await connectGateway({ entity: this.connecting.id, ...this.form });
                notifySuccess(this.$t('fees.gateway.saved', { name: this.connecting.name }));
                this.connecting = null;
                await this.load();
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field === 'entity' || field === 'account' ? '_' : field, messages[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
        async stop(entity) {
            const ok = await confirmAction({
                title: this.$t('fees.gateway.stopTitle', { name: entity.name }), message: this.$t('fees.gateway.stopMessage'), confirmLabel: this.$t('fees.gateway.stop'), danger: true,
            });
            if (!ok) return;
            try {
                await endGateway(entity.account.id);
                notifySuccess(this.$t('fees.gateway.stopped', { name: entity.name }));
                await this.load();
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            }
        },
    },
};
</script>
