<template>
    <div>
        <LoadingState v-if="!family && !error" :rows="8" />
        <ErrorState v-else-if="!family" :message="error" @retry="load" />
        <template v-else>
            <PageHeader :title="g.full_name" :subtitle="g.name_local">
                <template v-if="canEdit" #actions>
                    <button type="button" class="btn btn-primary" @click="startEdit">{{ $t('guardians.edit') }}</button>
                </template>
            </PageHeader>
            <div class="row g-3">
                <div class="col-lg-4">
                    <section class="card" aria-labelledby="guardian-details">
                        <div class="card-body">
                            <h2 id="guardian-details" class="h5">{{ $t('guardians.details') }}</h2>
                            <dl class="mb-0">
                                <template v-for="fact in facts" :key="fact.label">
                                    <dt>{{ fact.label }}</dt>
                                    <dd>{{ fact.value || '—' }}</dd>
                                </template>
                            </dl>
                        </div>
                    </section>
                </div>
                <div class="col-lg-8">
                    <section class="card mb-3" aria-labelledby="guardian-children">
                        <div class="card-body">
                            <h2 id="guardian-children" class="h5">{{ $t('guardians.childrenHere') }}</h2>
                            <p v-if="!family.children.length" class="text-body-secondary mb-0">{{ $t('guardians.noChildrenHere') }}</p>
                            <table v-else class="table vm-table mb-0">
                                <caption class="visually-hidden">{{ $t('guardians.childrenHere') }}</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">{{ $t('students.name') }}</th>
                                        <th scope="col">{{ $t('students.section') }}</th>
                                        <th scope="col">{{ $t('guardians.relation') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="child in family.children" :key="child.id">
                                        <td>
                                            <router-link :to="{ name: 'student', params: { id: child.student.id } }">{{ child.student.name }}</router-link>
                                            <span class="d-block small text-body-secondary">{{ child.student.admission_no }}</span>
                                        </td>
                                        <td>{{ child.student.section || '—' }}</td>
                                        <td>
                                            {{ $t(`guardians.relations.${child.relation}`) }}
                                            <span v-if="child.is_primary_contact" class="badge text-bg-primary ms-1">{{ $t('guardians.badges.primary') }}</span>
                                            <span v-if="child.custody_restricted" class="badge text-bg-danger ms-1">{{ $t('guardians.badges.custody') }}</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                    <section class="card mb-3" aria-labelledby="guardian-others">
                        <div class="card-body">
                            <h2 id="guardian-others" class="h5">{{ $t('guardians.otherGuardians') }}</h2>
                            <p v-if="!family.others.length" class="text-body-secondary mb-0">{{ $t('guardians.noOthers') }}</p>
                            <ul v-else class="list-unstyled mb-0">
                                <li v-for="other in family.others" :key="other.id" class="py-1">
                                    <router-link :to="{ name: 'guardian', params: { id: other.id } }">{{ other.full_name }}</router-link>
                                    <span class="text-body-secondary"> · {{ formatMobile(other.mobile) || $t('guardians.noMobile') }}</span>
                                    <span class="d-block small text-body-secondary">{{ other.of.map((o) => $t('guardians.relationOf', { relation: $t(`guardians.relations.${o.relation}`), name: o.student })).join(', ') }}</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                    <section v-if="family.past.length" class="card mb-3" aria-labelledby="guardian-past">
                        <div class="card-body">
                            <h2 id="guardian-past" class="h5">{{ $t('guardians.pastLinks') }}</h2>
                            <ul class="small mb-0">
                                <li v-for="link in family.past" :key="link.id">
                                    {{ $t('guardians.pastLine', { name: link.name, relation: $t(`guardians.relations.${link.relation}`), date: formatDate(link.ended_on), reason: link.reason, by: link.by || '—' }) }}
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </template>

        <AppDrawer :open="form !== null" :title="$t('guardians.editTitle', { name: g?.full_name })" @close="form = null">
            <form v-if="form" id="guardian-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <GuardianFields v-model="form" :errors="errors" :states="states" :ask-reason="mobileChanged" />
            </form>
            <template #footer>
                <button type="submit" form="guardian-form" class="btn btn-primary" :disabled="busy">{{ $t('students.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchGuardian, updateGuardian } from '@/api/guardians';
import { fetchStudentChoices } from '@/api/students';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';
import GuardianFields from '../components/GuardianFields.vue';
import { formatMobile, guardianBody, guardianForm } from '../guardians';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/** The family view (decision 94): a guardian, their children at this school, and the children's other guardians. */
export default {
    name: 'GuardianPage',
    components: { AppDrawer, ErrorState, FormErrors, GuardianFields, LoadingState, PageHeader },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return { family: null, states: [], error: null, errors: {}, form: null, busy: false };
    },
    computed: {
        g() {
            return this.family?.guardian;
        },
        canEdit() {
            return useSessionStore().can('guardians.profile.edit');
        },
        facts() {
            const g = this.g;
            const a = g.address ?? {};
            const state = this.states.find((s) => s.code === a.state)?.name ?? a.state;
            return [
                { label: this.$t('guardians.mobile'), value: formatMobile(g.mobile) },
                { label: this.$t('guardians.altMobile'), value: formatMobile(g.alt_mobile) },
                { label: this.$t('guardians.email'), value: g.email },
                { label: this.$t('guardians.language'), value: this.$t(`guardians.languages.${g.language}`) },
                { label: this.$t('guardians.occupation'), value: g.occupation },
                { label: this.$t('guardians.education'), value: g.education },
                { label: this.$t('guardians.incomeBand'), value: g.income_band ? this.$t(`guardians.incomeBands.${g.income_band}`) : null },
                { label: this.$t('guardians.address'), value: [a.line, a.city, state, a.pin_code].filter(Boolean).join(', ') },
            ];
        },
        mobileChanged() {
            const digits = (v) => (v ?? '').replace(/\D/g, '').slice(-10);
            return this.form !== null && digits(this.form.mobile) !== digits(this.g.mobile);
        },
    },
    watch: {
        id() {
            this.load();
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        formatMobile,
        async load() {
            this.error = null;
            try {
                const [family, choices] = await Promise.all([fetchGuardian(this.id), this.states.length ? null : fetchStudentChoices()]);
                this.family = family;
                if (choices) this.states = choices.states;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        startEdit() {
            this.errors = {};
            this.form = { ...guardianForm(this.g), mobile_reason: '' };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            try {
                this.family = await updateGuardian(this.id, guardianBody(this.form));
                notifySuccess(this.$t('guardians.saved', { name: this.g.full_name }));
                this.form = null;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
