<template>
    <section aria-labelledby="account-messages">
        <h2 id="account-messages" class="h5">{{ $t('notifications.preferences.title') }}</h2>
        <p class="text-body-secondary small">{{ $t('notifications.preferences.help') }}</p>
        <LoadingState v-if="loading" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <form v-else novalidate @submit.prevent="save">
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <caption class="visually-hidden">{{ $t('notifications.preferences.title') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('notifications.preferences.kind') }}</th>
                            <th v-for="channel in channels" :key="channel" scope="col" class="text-center">{{ $t(`notifications.channels.${channel}`) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope="row" class="fw-normal">
                                {{ $t('notifications.categories.transactional') }}
                                <small class="d-block text-body-secondary">{{ $t('notifications.preferences.alwaysSent') }}</small>
                            </th>
                            <td v-for="channel in channels" :key="channel" class="text-center">
                                <input type="checkbox" class="form-check-input" checked disabled :aria-label="choiceLabel('transactional', channel)">
                            </td>
                        </tr>
                        <tr v-for="category in categories" :key="category">
                            <th scope="row" class="fw-normal">{{ $t(`notifications.categories.${category}`) }}</th>
                            <td v-for="channel in channels" :key="channel" class="text-center">
                                <input v-model="choices[`${category}.${channel}`]" type="checkbox" class="form-check-input" :aria-label="choiceLabel(category, channel)">
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <fieldset class="row g-3 align-items-end">
                <legend class="h6">{{ $t('notifications.preferences.quietHours') }}</legend>
                <div class="col-sm-4 col-lg-3">
                    <TextField v-model="quiet.from" type="time" :label="$t('notifications.preferences.quietFrom')" :error="errors['quiet_hours.from']" required />
                </div>
                <div class="col-sm-4 col-lg-3">
                    <TextField v-model="quiet.to" type="time" :label="$t('notifications.preferences.quietTo')" :error="errors['quiet_hours.to']" required />
                </div>
                <p class="small text-body-secondary col-12 mt-0">{{ $t('notifications.preferences.quietHelp') }}</p>
            </fieldset>

            <button type="submit" class="btn btn-primary" :disabled="saving">{{ $t('notifications.preferences.save') }}</button>
        </form>
    </section>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchPreferences, savePreferences } from '@/api/messaging';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import TextField from '@/components/form/TextField.vue';
import { notifyError, notifySuccess } from '@/utils/notify';

/** Which messages may reach the person where, and when they are not to be disturbed. In-app messages always arrive. */
export default {
    name: 'NotificationPreferencesPanel',
    components: { ErrorState, LoadingState, TextField },
    data() {
        return { loading: true, error: null, saving: false, channels: [], categories: [], choices: {}, quiet: { from: '', to: '' }, errors: {} };
    },
    created() {
        this.load();
    },
    methods: {
        apply(preferences) {
            this.channels = preferences.channels;
            this.categories = [...new Set(preferences.choices.map((c) => c.category))];
            this.choices = Object.fromEntries(preferences.choices.map((c) => [`${c.category}.${c.channel}`, c.enabled]));
            this.quiet = { ...preferences.quiet_hours };
        },

        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.apply(await fetchPreferences());
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },

        choiceLabel(category, channel) {
            return this.$t('notifications.preferences.choice', { kind: this.$t(`notifications.categories.${category}`), channel: this.$t(`notifications.channels.${channel}`) });
        },

        async save() {
            this.saving = true;
            this.errors = {};
            try {
                const choices = Object.entries(this.choices).map(([key, enabled]) => {
                    const [category, channel] = key.split('.');
                    return { category, channel, enabled };
                });
                this.apply(await savePreferences({ quiet_hours: this.quiet, choices }));
                notifySuccess(this.$t('notifications.preferences.saved'));
            } catch (error) {
                const errors = error.response?.status === 422 ? error.response.data.errors || {} : {};
                this.errors = Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
                if (!this.errors['quiet_hours.from'] && !this.errors['quiet_hours.to']) notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>
