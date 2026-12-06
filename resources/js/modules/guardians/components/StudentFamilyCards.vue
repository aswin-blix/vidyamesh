<template>
    <div>
        <section class="card mb-3" aria-labelledby="student-guardians">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <h2 id="student-guardians" class="h5 mb-0 me-auto">{{ $t('guardians.title') }}</h2>
                    <button v-if="canCreate" type="button" class="btn btn-outline-primary btn-sm" @click="startAdd">{{ $t('guardians.add') }}</button>
                </div>
                <LoadingState v-if="!family && !error" :rows="2" />
                <ErrorState v-else-if="!family" :message="error" @retry="load" />
                <template v-else>
                    <p v-if="!family.guardians.length" class="text-body-secondary mb-0">{{ $t('guardians.none') }}</p>
                    <p v-else-if="!family.guardians.some((g) => g.is_primary_contact)" class="small text-warning-emphasis">{{ $t('guardians.noPrimary') }}</p>
                    <ul class="list-unstyled mb-0">
                        <li v-for="link in family.guardians" :key="link.id" class="border-bottom py-2">
                            <div class="d-flex flex-wrap align-items-start gap-2">
                                <div class="me-auto">
                                    <router-link :to="{ name: 'guardian', params: { id: link.guardian.id } }" class="fw-semibold">{{ link.guardian.full_name }}</router-link>
                                    <span class="text-body-secondary"> · {{ $t(`guardians.relations.${link.relation}`) }}</span>
                                    <span v-if="link.guardian.name_local" class="d-block small">{{ link.guardian.name_local }}</span>
                                    <span class="d-block small">
                                        <a v-if="link.guardian.mobile" :href="`tel:${link.guardian.mobile}`">{{ formatMobile(link.guardian.mobile) }}</a>
                                        <span v-else class="text-body-secondary">{{ $t('guardians.noMobile') }}</span>
                                    </span>
                                    <span class="d-flex flex-wrap gap-1 mt-1">
                                        <span v-for="badge in badges(link)" :key="badge.key" class="badge" :class="badge.css">{{ badge.label }}</span>
                                    </span>
                                    <span v-if="link.custody_restricted" class="d-block small text-danger-emphasis mt-1">{{ link.restriction_note }}</span>
                                </div>
                                <div class="text-nowrap">
                                    <button v-if="canEdit" type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('guardians.changeLink')}: ${link.guardian.full_name}`" @click="startEdit(link)">{{ $t('guardians.changeLink') }}</button>
                                    <button v-if="canEnd" type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('guardians.unlink')}: ${link.guardian.full_name}`" @click="startEnd(link)">{{ $t('guardians.unlink') }}</button>
                                </div>
                            </div>
                        </li>
                    </ul>
                    <details v-if="family.past.length" class="mt-2">
                        <summary class="small">{{ $t('guardians.pastCount', { count: family.past.length }, family.past.length) }}</summary>
                        <ul class="small mb-0 mt-1">
                            <li v-for="link in family.past" :key="link.id">
                                {{ $t('guardians.pastLine', { name: link.name, relation: $t(`guardians.relations.${link.relation}`), date: formatDate(link.ended_on), reason: link.reason, by: link.by || '—' }) }}
                            </li>
                        </ul>
                    </details>
                </template>
            </div>
        </section>

        <section v-if="family" class="card mb-3" aria-labelledby="student-pickup">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <h2 id="student-pickup" class="h5 mb-0 me-auto">{{ $t('guardians.pickup.title') }}</h2>
                    <button v-if="canEdit" type="button" class="btn btn-outline-primary btn-sm" @click="startPickup(null)">{{ $t('guardians.pickup.add') }}</button>
                </div>
                <p class="small text-body-secondary">{{ $t('guardians.pickup.help') }}</p>
                <p v-if="!currentPickup.length" class="text-body-secondary mb-0">{{ $t('guardians.pickup.none') }}</p>
                <ul v-else class="list-unstyled mb-0">
                    <li v-for="person in currentPickup" :key="person.id" class="border-bottom py-2 d-flex flex-wrap align-items-start gap-2">
                        <div class="vm-pickup-photo border rounded d-flex align-items-center justify-content-center">
                            <img v-if="person.photo?.url" :src="person.photo.url" :alt="$t('students.photoOf', { name: person.name })" class="mw-100 mh-100">
                            <AppIcon v-else name="user" class="text-body-secondary" />
                        </div>
                        <div class="me-auto">
                            <span class="fw-semibold">{{ person.name }}</span><span class="text-body-secondary"> · {{ person.relation }}</span>
                            <span class="d-block small">
                                <a v-if="person.mobile" :href="`tel:${person.mobile}`">{{ formatMobile(person.mobile) }}</a>
                                <span v-else class="text-body-secondary">{{ $t('guardians.noMobile') }}</span>
                            </span>
                            <span class="d-block small text-body-secondary">{{ person.valid_until ? $t('guardians.pickup.until', { date: formatDate(person.valid_until) }) : $t('guardians.pickup.noEnd') }}</span>
                        </div>
                        <div v-if="canEdit" class="text-nowrap">
                            <button type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('guardians.changeLink')}: ${person.name}`" @click="startPickup(person)">{{ $t('guardians.changeLink') }}</button>
                            <button type="button" class="btn btn-outline-danger btn-sm" :aria-label="`${$t('guardians.pickup.remove')}: ${person.name}`" @click="startRemovePickup(person)">{{ $t('guardians.pickup.remove') }}</button>
                        </div>
                    </li>
                </ul>
                <details v-if="pastPickup.length" class="mt-2">
                    <summary class="small">{{ $t('guardians.pickup.pastCount', { count: pastPickup.length }, pastPickup.length) }}</summary>
                    <ul class="small mb-0 mt-1">
                        <li v-for="person in pastPickup" :key="person.id">
                            {{ person.removed_on ? $t('guardians.pickup.removedLine', { name: person.name, relation: person.relation, date: formatDate(person.removed_on), reason: person.removed_reason }) : $t('guardians.pickup.expiredLine', { name: person.name, relation: person.relation, date: formatDate(person.valid_until) }) }}
                        </li>
                    </ul>
                </details>
            </div>
        </section>

        <section v-if="family" class="card mb-3" aria-labelledby="student-siblings">
            <div class="card-body">
                <h2 id="student-siblings" class="h5">{{ $t('guardians.siblings') }}</h2>
                <p v-if="!family.siblings.length" class="text-body-secondary mb-0">{{ $t('guardians.noSiblings') }}</p>
                <ul v-else class="list-unstyled mb-0">
                    <li v-for="sibling in family.siblings" :key="sibling.id" class="py-1">
                        <router-link :to="{ name: 'student', params: { id: sibling.id } }">{{ sibling.name }}</router-link>
                        <span class="text-body-secondary"> · {{ sibling.section || '—' }}</span>
                        <span class="d-block small text-body-secondary">{{ $t('guardians.through', { names: sibling.through.join(', ') }) }}</span>
                    </li>
                </ul>
            </div>
        </section>

        <AppDrawer :open="adding !== null" :title="$t('guardians.addTitle', { name: student.full_name })" @close="adding = null">
            <template v-if="adding">
                <form v-if="adding.step === 'mobile'" id="guardian-find-form" novalidate @submit.prevent="find">
                    <p class="small text-body-secondary">{{ $t('guardians.findHelp') }}</p>
                    <FormErrors :errors="errors" />
                    <TextField v-model="adding.mobile" :label="$t('guardians.mobile')" type="tel" inputmode="tel" autocomplete="off" :error="errors.mobile" required />
                    <button type="button" class="btn btn-link btn-sm px-0" @click="choose(null)">{{ $t('guardians.noMobileAdd') }}</button>
                </form>
                <div v-else-if="adding.step === 'matches'">
                    <p>{{ $t('guardians.matchesFound', { count: adding.matches.length, mobile: formatMobile(adding.normalized) }, adding.matches.length) }}</p>
                    <ul class="list-unstyled">
                        <li v-for="match in adding.matches" :key="match.id" class="border rounded p-2 mb-2">
                            <span class="fw-semibold">{{ match.full_name }}</span>
                            <span v-if="match.name_local" class="d-block small">{{ match.name_local }}</span>
                            <span class="d-block small text-body-secondary">{{ match.children.length ? $t('guardians.matchChildren', { names: match.children.map((c) => `${c.name} (${c.section || '—'})`).join(', ') }) : $t('guardians.matchNoChildren') }}</span>
                            <button type="button" class="btn btn-outline-primary btn-sm mt-2" :disabled="family.guardians.some((g) => g.guardian.id === match.id)" @click="choose(match)">
                                {{ family.guardians.some((g) => g.guardian.id === match.id) ? $t('guardians.alreadyHere') : $t('guardians.linkThis', { name: match.full_name }) }}
                            </button>
                        </li>
                    </ul>
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="choose(null)">{{ $t('guardians.addNewInstead') }}</button>
                </div>
                <form v-else id="guardian-add-form" novalidate @submit.prevent="save">
                    <FormErrors :errors="errors" />
                    <p v-if="adding.chosen" class="mb-3">{{ $t('guardians.linking', { name: adding.chosen.full_name }) }}</p>
                    <GuardianFields v-else v-model="adding.details" prefix="new." :errors="errors" :states="states" :copy-from="student.address" />
                    <LinkFields v-model="adding.link" :errors="errors" />
                </form>
            </template>
            <template #footer>
                <button v-if="adding?.step === 'mobile'" type="submit" form="guardian-find-form" class="btn btn-primary" :disabled="busy">{{ $t('guardians.find') }}</button>
                <button v-else-if="adding?.step === 'details'" type="submit" form="guardian-add-form" class="btn btn-primary" :disabled="busy">{{ adding.chosen ? $t('guardians.linkButton') : $t('guardians.addButton') }}</button>
                <button v-if="adding && adding.step !== 'mobile'" type="button" class="btn btn-outline-secondary" @click="back">{{ $t('guardians.back') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="adding = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="editing !== null" :title="$t('guardians.changeLinkTitle', { name: editing?.name })" @close="editing = null">
            <form v-if="editing" id="guardian-link-form" novalidate @submit.prevent="saveLink">
                <FormErrors :errors="errors" />
                <LinkFields v-model="editing.link" :errors="errors" />
            </form>
            <template #footer>
                <button type="submit" form="guardian-link-form" class="btn btn-primary" :disabled="busy">{{ $t('students.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="editing = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="ending !== null" :title="$t('guardians.unlinkTitle', { name: ending?.name, student: student.full_name })" @close="ending = null">
            <form v-if="ending" id="guardian-end-form" novalidate @submit.prevent="end">
                <p class="small text-body-secondary">{{ $t('guardians.unlinkHelp') }}</p>
                <FormErrors :errors="errors" />
                <TextField v-model="ending.reason" :label="$t('classLists.reason')" :maxlength="300" :error="errors.reason" required />
            </form>
            <template #footer>
                <button type="submit" form="guardian-end-form" class="btn btn-danger" :disabled="busy">{{ $t('guardians.unlink') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="ending = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
        <AppDrawer :open="pickup !== null" :title="pickup?.id ? $t('guardians.pickup.editTitle', { name: pickup.savedName }) : $t('guardians.pickup.addTitle', { name: student.full_name })" @close="pickup = null">
            <form v-if="pickup" id="pickup-form" novalidate @submit.prevent="savePickup">
                <FormErrors :errors="errors" />
                <StudentPhoto v-model="pickup.photo" :url="pickup.photoUrl" :name="pickup.name" category="guardians.pickup_photo" :label="$t('guardians.pickup.photo')" :error="errors.photo" />
                <TextField v-model="pickup.name" :label="$t('guardians.fullName')" :maxlength="150" :error="errors.name" required />
                <TextField v-model="pickup.relation" :label="$t('guardians.relation')" :hint="$t('guardians.pickup.relationHint')" :maxlength="50" :error="errors.relation" required />
                <TextField v-model="pickup.mobile" :label="$t('guardians.mobile')" type="tel" inputmode="tel" autocomplete="off" :error="errors.mobile" />
                <DateField v-model="pickup.valid_until" :label="$t('guardians.pickup.lastDate')" :hint="$t('guardians.pickup.lastDateHint')" :error="errors.valid_until" />
            </form>
            <template #footer>
                <button type="submit" form="pickup-form" class="btn btn-primary" :disabled="busy">{{ $t('students.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="pickup = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="removingPickup !== null" :title="$t('guardians.pickup.removeTitle', { name: removingPickup?.name })" @close="removingPickup = null">
            <form v-if="removingPickup" id="pickup-remove-form" novalidate @submit.prevent="removePickup">
                <FormErrors :errors="errors" />
                <TextField v-model="removingPickup.reason" :label="$t('classLists.reason')" :maxlength="300" :error="errors.reason" required />
            </form>
            <template #footer>
                <button type="submit" form="pickup-remove-form" class="btn btn-danger" :disabled="busy">{{ $t('guardians.pickup.remove') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="removingPickup = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { addGuardian, addPickupPerson, endGuardianLink, fetchStudentFamily, findGuardiansByMobile, removePickupPerson, updateGuardianLink, updatePickupPerson } from '@/api/guardians';
import { fetchStudentChoices } from '@/api/students';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppModal from '@/components/layout/AppModal.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import StudentPhoto from '@/modules/students/components/StudentPhoto.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';
import { blankGuardian, blankLink, formatMobile, guardianBody } from '../guardians';
import GuardianFields from './GuardianFields.vue';
import LinkFields from './LinkFields.vue';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * A student's guardians, pickup persons (decision 95) and brothers and sisters, on the student's page (decision 94). Adding
 * starts from the mobile number: the guardians the organization has with it are offered first.
 */
export default {
    name: 'StudentFamilyCards',
    components: { AppDrawer, AppIcon, AppModal, DateField, ErrorState, FormErrors, GuardianFields, LinkFields, LoadingState, StudentPhoto, TextField },
    props: {
        student: { type: Object, required: true },
    },
    data() {
        return { family: null, states: [], error: null, errors: {}, adding: null, editing: null, ending: null, pickup: null, removingPickup: null, busy: false };
    },
    computed: {
        canCreate() {
            return useSessionStore().can('guardians.profile.create');
        },
        canEdit() {
            return useSessionStore().can('guardians.profile.edit');
        },
        canEnd() {
            return useSessionStore().can('guardians.link.end');
        },
        currentPickup() {
            return this.family.pickup.filter((p) => p.current);
        },
        pastPickup() {
            return this.family.pickup.filter((p) => !p.current);
        },
    },
    watch: {
        'student.id'() {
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
                this.family = await fetchStudentFamily(this.student.id);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        badges(link) {
            const list = [];
            if (link.is_primary_contact) list.push({ key: 'primary', css: 'text-bg-primary', label: this.$t('guardians.badges.primary') });
            if (link.is_fee_payer) list.push({ key: 'fees', css: 'text-bg-light', label: this.$t('guardians.badges.fees') });
            if (link.lives_with) list.push({ key: 'lives', css: 'text-bg-light', label: this.$t('guardians.badges.lives') });
            if (link.can_pickup) list.push({ key: 'pickup', css: 'text-bg-light', label: this.$t('guardians.badges.pickup') });
            if (link.custody_restricted) list.push({ key: 'custody', css: 'text-bg-danger', label: this.$t('guardians.badges.custody') });
            return list;
        },
        async startAdd() {
            this.errors = {};
            this.adding = { step: 'mobile', mobile: '', normalized: '', matches: [], chosen: null, details: null, link: blankLink() };
            if (!this.states.length) this.states = (await fetchStudentChoices()).states;
        },
        async find() {
            this.busy = true;
            this.errors = {};
            try {
                const result = await findGuardiansByMobile(this.adding.mobile);
                this.adding.normalized = result.meta.mobile;
                this.adding.matches = result.data;
                if (result.data.length) this.adding.step = 'matches';
                else this.choose(null);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        choose(match) {
            this.errors = {};
            this.adding.chosen = match;
            this.adding.details = match ? null : blankGuardian(this.adding.normalized ? formatMobile(this.adding.normalized) : '');
            this.adding.step = 'details';
        },
        back() {
            this.errors = {};
            this.adding.step = this.adding.step === 'details' && this.adding.matches.length ? 'matches' : 'mobile';
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const { chosen, details, link } = this.adding;
            const body = { ...link, restriction_note: link.restriction_note || null, ...(chosen ? { guardian: chosen.id } : { new: guardianBody(details) }) };
            try {
                this.family = await addGuardian(this.student.id, body);
                notifySuccess(this.$t('guardians.added', { name: chosen?.full_name ?? details.full_name, student: this.student.full_name }));
                this.adding = null;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startEdit(link) {
            this.errors = {};
            const { id, guardian, ...fields } = link;
            this.editing = { id, name: guardian.full_name, link: { ...fields, restriction_note: fields.restriction_note ?? '' } };
        },
        async saveLink() {
            this.busy = true;
            this.errors = {};
            const { link } = this.editing;
            try {
                this.family = await updateGuardianLink(this.editing.id, { ...link, restriction_note: link.restriction_note || null });
                notifySuccess(this.$t('guardians.linkSaved', { name: this.editing.name }));
                this.editing = null;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startPickup(person) {
            this.errors = {};
            this.pickup = person
                ? { id: person.id, savedName: person.name, name: person.name, relation: person.relation, mobile: person.mobile ? formatMobile(person.mobile) : '', valid_until: person.valid_until, photo: person.photo?.id ?? null, photoUrl: person.photo?.url ?? null }
                : { id: null, name: '', relation: '', mobile: '', valid_until: null, photo: null, photoUrl: null };
        },
        async savePickup() {
            this.busy = true;
            this.errors = {};
            const p = this.pickup;
            const body = { name: p.name, relation: p.relation, mobile: p.mobile || null, valid_until: p.valid_until || null, photo: p.photo };
            try {
                this.family = p.id ? await updatePickupPerson(p.id, body) : await addPickupPerson(this.student.id, body);
                notifySuccess(this.$t('guardians.pickup.saved', { name: p.name }));
                this.pickup = null;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startRemovePickup(person) {
            this.errors = {};
            this.removingPickup = { id: person.id, name: person.name, reason: '' };
        },
        async removePickup() {
            this.busy = true;
            this.errors = {};
            try {
                this.family = await removePickupPerson(this.removingPickup.id, this.removingPickup.reason);
                notifySuccess(this.$t('guardians.pickup.removedDone', { name: this.removingPickup.name }));
                this.removingPickup = null;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startEnd(link) {
            this.errors = {};
            this.ending = { id: link.id, name: link.guardian.full_name, reason: '' };
        },
        async end() {
            this.busy = true;
            this.errors = {};
            try {
                this.family = await endGuardianLink(this.ending.id, this.ending.reason);
                notifySuccess(this.$t('guardians.unlinked', { name: this.ending.name }));
                this.ending = null;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>

<style scoped>
.vm-pickup-photo {
    width: 3.5rem;
    height: 4.5rem;
    background: var(--bs-tertiary-bg);
}
</style>
