<template>
    <div>
        <PageHeader :title="$t('schoolSetup.title')" :subtitle="$t('schoolSetup.intro')">
            <template #actions>
                <RouterLink v-if="$route.query.from === 'setup'" :to="{ name: 'setup' }" class="btn btn-outline-secondary">{{ $t('setup.back') }}</RouterLink>
            </template>
        </PageHeader>
        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />

        <template v-else-if="form">
            <section class="card mb-4" aria-labelledby="school-profile">
                <div class="card-body">
                    <h2 id="school-profile" class="h5">{{ $t('schoolSetup.profile.title') }}</h2>
                    <p class="small text-body-secondary">{{ $t('schoolSetup.profile.help', { address: profile.web_address }) }}</p>
                    <form id="profile-form" novalidate @submit.prevent="saveProfile">
                        <FormErrors :errors="errors" />
                        <fieldset :disabled="!canEdit">
                            <div class="row gx-3">
                                <div class="col-md-6"><TextField v-model="form.name" :label="$t('schoolSetup.profile.name')" :maxlength="150" :error="errors.name" required /></div>
                                <div class="col-md-6"><TextField v-model="form.name_local" :label="$t('schoolSetup.profile.nameLocal')" :maxlength="150" :error="errors.name_local" /></div>
                                <div class="col-md-4"><SelectField v-model="form.board" :label="$t('schoolSetup.profile.board')" :options="boardOptions" :placeholder="$t('schoolSetup.profile.choose')" :error="errors.board" /></div>
                                <div class="col-md-4"><TextField v-model="form.institution_type" :label="$t('schoolSetup.profile.institutionType')" :hint="$t('schoolSetup.profile.institutionTypeHint')" :maxlength="30" :error="errors.institution_type" /></div>
                                <div class="col-md-4"><TextField v-model="form.medium" :label="$t('schoolSetup.profile.medium')" :hint="$t('schoolSetup.profile.mediumHint')" :maxlength="30" :error="errors.medium" /></div>
                                <div class="col-md-6"><TextField v-model="form.affiliation_no" :label="$t('schoolSetup.profile.affiliationNo')" :maxlength="30" :error="errors.affiliation_no" /></div>
                                <div class="col-md-6"><TextField v-model="form.udise_code" :label="$t('schoolSetup.profile.udise')" :hint="$t('schoolSetup.profile.udiseHint')" inputmode="numeric" :maxlength="11" :error="errors.udise_code" /></div>
                                <div class="col-12">
                                    <div class="mb-3">
                                        <label for="school-address" class="form-label">{{ $t('schoolSetup.profile.address') }}</label>
                                        <textarea id="school-address" v-model="form.address" class="form-control" :class="{ 'is-invalid': errors.address }" rows="2" maxlength="500" />
                                        <div v-if="errors.address" class="invalid-feedback">{{ errors.address }}</div>
                                    </div>
                                </div>
                                <div class="col-md-4"><TextField v-model="form.city" :label="$t('schoolSetup.profile.city')" :maxlength="100" :error="errors.city" /></div>
                                <div class="col-md-4"><SelectField v-model="form.state" :label="$t('schoolSetup.profile.state')" :options="stateOptions" :placeholder="$t('schoolSetup.profile.choose')" :error="errors.state" /></div>
                                <div class="col-md-4"><TextField v-model="form.pin_code" :label="$t('schoolSetup.profile.pinCode')" inputmode="numeric" :maxlength="6" :error="errors.pin_code" /></div>
                                <div class="col-md-6"><TextField v-model="form.phone" :label="$t('schoolSetup.profile.phone')" type="tel" :maxlength="15" :error="errors.phone" /></div>
                                <div class="col-md-6"><TextField v-model="form.email" :label="$t('schoolSetup.profile.email')" type="email" :maxlength="255" :error="errors.email" /></div>
                            </div>
                        </fieldset>
                        <button v-if="canEdit" type="submit" class="btn btn-primary" :disabled="busy">{{ $t('schoolSetup.save') }}</button>
                    </form>
                </div>
            </section>

            <section class="card" aria-labelledby="school-branding">
                <div class="card-body">
                    <h2 id="school-branding" class="h5">{{ $t('schoolSetup.branding.title') }}</h2>
                    <p class="small text-body-secondary">{{ $t('schoolSetup.branding.help') }}</p>
                    <FormErrors :errors="brandingErrors" />
                    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
                        <BrandingPicture
                            v-for="key in pictures"
                            :key="key"
                            v-model="branding[key]"
                            :url="profile.branding[key]?.id === branding[key] ? profile.branding[key]?.url : null"
                            :label="$t(`schoolSetup.branding.${key}`)"
                            :hint="$t(`schoolSetup.branding.${key}Hint`)"
                            :editable="canEdit"
                            :error="brandingErrors[key]"
                            @failed="(message) => notifyError(message)"
                        />
                    </div>
                    <div class="mb-3" style="max-width: 22rem">
                        <label for="school-accent" class="form-label">{{ $t('schoolSetup.branding.accent') }}</label>
                        <div class="d-flex gap-2 align-items-center">
                            <input id="school-accent-picker" v-model="branding.accent" type="color" class="form-control form-control-color" :disabled="!canEdit" :aria-label="$t('schoolSetup.branding.accentPicker')">
                            <input id="school-accent" v-model="branding.accent" type="text" class="form-control font-monospace" :class="{ 'is-invalid': brandingErrors.accent }" maxlength="7" placeholder="#244b9b" :disabled="!canEdit" aria-describedby="school-accent-hint">
                            <button v-if="canEdit && branding.accent" type="button" class="btn btn-link btn-sm" @click="branding.accent = null">{{ $t('schoolSetup.branding.accentDefault') }}</button>
                        </div>
                        <div id="school-accent-hint" class="form-text">{{ $t('schoolSetup.branding.accentHint') }}</div>
                        <div v-if="brandingErrors.accent" class="invalid-feedback d-block">{{ brandingErrors.accent }}</div>
                    </div>
                    <button v-if="canEdit" type="button" class="btn btn-primary" :disabled="busy" @click="saveBranding">{{ $t('schoolSetup.branding.save') }}</button>
                </div>
            </section>
        </template>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchSchoolProfile, updateBranding, updateSchoolProfile } from '@/api/school';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { notifyError, notifySuccess } from '@/utils/notify';
import BrandingPicture from '../components/BrandingPicture.vue';

const PICTURES = ['logo', 'letterhead', 'signature', 'stamp'];
const FIELDS = ['name', 'name_local', 'board', 'institution_type', 'medium', 'affiliation_no', 'udise_code', 'address', 'city', 'pin_code', 'phone', 'email'];

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/** Settings → School profile: what the school prints and shows about itself (decision 78). */
export default {
    name: 'SchoolProfilePage',
    components: { BrandingPicture, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return {
            profile: null, meta: null, form: null, branding: null,
            loading: true, error: null, busy: false, errors: {}, brandingErrors: {},
            pictures: PICTURES,
        };
    },
    computed: {
        canEdit() {
            return useSessionStore().can('school.profile.edit');
        },
        boardOptions() {
            return this.meta.boards.map((b) => ({ value: b, label: this.$t(`signup.boards.${b}`) }));
        },
        stateOptions() {
            return this.meta.states.map((s) => ({ value: s.code, label: s.name }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        notifyError,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchSchoolProfile();
                this.meta = result.meta;
                this.fill(result.data);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        fill(profile) {
            this.profile = profile;
            this.form = { ...Object.fromEntries(FIELDS.map((f) => [f, profile[f] ?? ''])), state: profile.state?.code ?? '' };
            this.branding = { accent: profile.branding.accent, ...Object.fromEntries(PICTURES.map((p) => [p, profile.branding[p]?.id ?? null])) };
        },
        async saveProfile() {
            this.busy = true;
            this.errors = {};
            try {
                const values = Object.fromEntries(Object.entries(this.form).map(([k, v]) => [k, v === '' ? null : v]));
                const saved = await updateSchoolProfile(values);
                this.profile = saved;
                notifySuccess(this.$t('schoolSetup.profile.saved'));
                // The name shows in the menu and on the sign-in page.
                await useSessionStore().reloadWorkspace();
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async saveBranding() {
            this.busy = true;
            this.brandingErrors = {};
            try {
                const saved = await updateBranding({ ...this.branding, accent: this.branding.accent || null });
                this.fill({ ...saved, ...Object.fromEntries(FIELDS.map((f) => [f, saved[f]])) });
                notifySuccess(this.$t('schoolSetup.branding.saved'));
                await useSessionStore().reloadWorkspace();
            } catch (error) {
                this.brandingErrors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
