<template>
    <section class="card mb-3" aria-labelledby="staff-sign-in">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                <h2 id="staff-sign-in" class="h5 mb-0 me-auto">{{ $t('staff.signIn.title') }}</h2>
                <template v-if="state?.can_manage && !readOnly">
                    <button v-if="state.status !== 'active'" type="button" class="btn btn-outline-primary btn-sm" @click="startGive">{{ state.status === 'ended' ? $t('staff.signIn.giveAgain') : $t('staff.signIn.give') }}</button>
                    <template v-else>
                        <button type="button" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="resend">{{ $t('staff.signIn.resend') }}</button>
                        <button type="button" class="btn btn-outline-danger btn-sm" @click="ending = { reason: '', error: null }">{{ $t('staff.signIn.end') }}</button>
                    </template>
                </template>
            </div>
            <LoadingState v-if="!state && !error" :rows="2" />
            <ErrorState v-else-if="!state" :message="error" @retry="load" />
            <template v-else>
                <p v-if="state.status === 'none'" class="text-body-secondary mb-0">{{ state.contact ? $t('staff.signIn.none', { contact: state.contact }) : $t('staff.signIn.noContact') }}</p>
                <dl v-else class="row mb-0">
                    <dt class="col-sm-4">{{ $t('staff.signIn.login') }}</dt>
                    <dd class="col-sm-8">{{ state.login }}</dd>
                    <dt class="col-sm-4">{{ $t('staff.status') }}</dt>
                    <dd class="col-sm-8">
                        <span v-if="state.status === 'ended'" class="badge text-bg-secondary">{{ $t('staff.signIn.ended') }}</span>
                        <span v-else-if="state.has_password" class="badge text-bg-success">{{ $t('staff.signIn.active') }}</span>
                        <span v-else class="badge text-bg-warning">{{ $t('staff.signIn.invited') }}</span>
                        <small v-if="state.last_used_at" class="d-block text-body-secondary">{{ $t('staff.signIn.lastUsed', { date: formatDateTime(state.last_used_at) }) }}</small>
                    </dd>
                    <dt class="col-sm-4">{{ $t('staff.signIn.roles') }}</dt>
                    <dd class="col-sm-8">{{ state.roles.map((r) => r.name).join(', ') || '—' }}</dd>
                </dl>
            </template>
        </div>

        <AppModal :open="!!giving" :title="$t('staff.signIn.giveTitle', { name: staffName })" @close="giving = null">
            <form v-if="giving" id="staff-sign-in-form" novalidate @submit.prevent="give">
                <p class="small text-body-secondary">{{ $t('staff.signIn.giveHelp', { contact: state.contact }) }}</p>
                <FormErrors :errors="giving.errors" />
                <fieldset>
                    <legend class="form-label fs-6">{{ $t('staff.signIn.roles') }}</legend>
                    <div v-for="role in state.choices" :key="role.id" class="form-check">
                        <input :id="`sign-in-role-${role.id}`" v-model="giving.roles" class="form-check-input" type="checkbox" :value="role.id">
                        <label :for="`sign-in-role-${role.id}`" class="form-check-label">{{ role.name }}</label>
                    </div>
                </fieldset>
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="giving = null">{{ $t('common.cancel') }}</button>
                <button type="submit" form="staff-sign-in-form" class="btn btn-primary" :disabled="busy || !giving?.roles.length">{{ $t('staff.signIn.giveButton') }}</button>
            </template>
        </AppModal>

        <AppModal :open="!!ending" :title="$t('staff.signIn.endTitle', { name: staffName })" @close="ending = null">
            <template v-if="ending">
                <p class="small text-body-secondary">{{ $t('staff.signIn.endHelp') }}</p>
                <TextField v-model="ending.reason" :label="$t('staff.reason')" :maxlength="300" :error="ending.error" required />
            </template>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="ending = null">{{ $t('common.cancel') }}</button>
                <button type="button" class="btn btn-danger" :disabled="busy" @click="end">{{ $t('staff.signIn.end') }}</button>
            </template>
        </AppModal>
    </section>
</template>

<script>
import { errorMessage } from '@/api/client';
import { endStaffSignIn, fetchStaffSignIn, giveStaffSignIn, resendStaffInvitation } from '@/api/staff';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import { formatDateTime } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

/**
 * A member of staff's sign-in (decision 103): given with roles by those who manage roles, an
 * invitation to choose a password sent again on request, and ended with a reason.
 */
export default {
    name: 'StaffSignInCard',
    components: { AppModal, ErrorState, FormErrors, LoadingState, TextField },
    props: {
        staffId: { type: String, required: true },
        staffName: { type: String, required: true },
        readOnly: { type: Boolean, default: false },
    },
    data() {
        return { state: null, error: null, giving: null, ending: null, busy: false };
    },
    created() {
        this.load();
    },
    methods: {
        formatDateTime,
        async load() {
            this.error = null;
            try {
                this.state = await fetchStaffSignIn(this.staffId);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        startGive() {
            this.giving = { roles: [], errors: {} };
        },
        async give() {
            this.busy = true;
            this.giving.errors = {};
            try {
                this.state = await giveStaffSignIn(this.staffId, this.giving.roles);
                notifySuccess(this.$t('staff.signIn.given', { name: this.staffName }));
                this.giving = null;
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.giving.errors = errors ? Object.fromEntries(Object.entries(errors).map(([k, m]) => [k, m[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
        async resend() {
            this.busy = true;
            try {
                this.state = await resendStaffInvitation(this.staffId);
                notifySuccess(this.$t('staff.signIn.resent', { name: this.staffName }));
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async end() {
            this.busy = true;
            try {
                this.state = await endStaffSignIn(this.staffId, this.ending.reason);
                notifySuccess(this.$t('staff.signIn.endedDone', { name: this.staffName }));
                this.ending = null;
            } catch (error) {
                this.ending.error = errorMessage(error, 'reason') || errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
