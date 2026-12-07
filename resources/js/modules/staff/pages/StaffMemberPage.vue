<template>
    <div>
        <LoadingState v-if="!member && !error" :rows="6" />
        <ErrorState v-else-if="!member" :message="error" @retry="load" />
        <template v-else>
            <PageHeader :title="member.full_name ?? member.name" :subtitle="subtitle">
                <template v-if="!member.directory && member.status === 'active'" #actions>
                    <button v-if="canRelieve" type="button" class="btn btn-outline-danger" @click="relieving = { on: today(), reason: '', errors: {} }">{{ $t('staff.relieve') }}</button>
                    <router-link v-if="canEdit" :to="{ name: 'staff-edit', params: { id } }" class="btn btn-primary">{{ $t('staff.edit') }}</router-link>
                </template>
            </PageHeader>

            <div v-if="member.status === 'relieved'" class="alert alert-secondary" role="status">
                {{ $t('staff.relievedNote', { date: formatDate(member.relieved_on), reason: member.relieving_reason }) }}
            </div>

            <div class="row g-3">
                <div class="col-lg-4">
                    <section class="card" aria-labelledby="staff-summary">
                        <div class="card-body">
                            <h2 id="staff-summary" class="visually-hidden">{{ $t('staff.summary') }}</h2>
                            <div class="vm-staff-photo border rounded d-flex align-items-center justify-content-center mb-3">
                                <img v-if="member.photo?.url" :src="member.photo.url" :alt="$t('students.photoOf', { name: member.full_name ?? member.name })" class="mw-100 mh-100">
                                <AppIcon v-else name="user" class="text-body-secondary" />
                            </div>
                            <p v-if="member.name_local" class="mb-1">{{ member.name_local }}</p>
                            <dl class="mb-0">
                                <template v-if="!member.directory">
                                    <dt>{{ $t('staff.employeeCode') }}</dt>
                                    <dd>{{ member.employee_code }}</dd>
                                </template>
                                <dt>{{ $t('staff.mobile') }}</dt>
                                <dd><a v-if="member.mobile" :href="`tel:${member.mobile}`">{{ formatMobile(member.mobile) }}</a><template v-else>—</template></dd>
                                <template v-if="!member.directory">
                                    <dt>{{ $t('staff.email') }}</dt>
                                    <dd>{{ member.email || '—' }}</dd>
                                </template>
                            </dl>
                            <p v-if="member.directory" class="small text-body-secondary mt-3 mb-0">{{ $t('staff.directoryNote') }}</p>
                        </div>
                    </section>
                </div>
                <div v-if="!member.directory" class="col-lg-8">
                    <section class="card mb-3" aria-labelledby="staff-work">
                        <div class="card-body">
                            <h2 id="staff-work" class="h5">{{ $t('staff.work') }}</h2>
                            <dl class="row mb-0">
                                <template v-for="fact in work" :key="fact.label">
                                    <dt class="col-sm-4">{{ fact.label }}</dt>
                                    <dd class="col-sm-8">
                                        <router-link v-if="fact.link" :to="fact.link">{{ fact.value }}</router-link>
                                        <template v-else>{{ fact.value || '—' }}</template>
                                    </dd>
                                </template>
                            </dl>
                        </div>
                    </section>
                    <section v-if="teaching" class="card mb-3" aria-labelledby="staff-teaching">
                        <div class="card-body">
                            <h2 id="staff-teaching" class="h5">{{ $t('staff.teaching.thisYear') }}</h2>
                            <p v-if="!teaching.class_teacher_of.length && !teaching.subjects.length && !teaching.batches.length" class="text-body-secondary mb-0">{{ $t('staff.teaching.nothingYet') }}</p>
                            <dl v-else class="row mb-0">
                                <template v-if="teaching.class_teacher_of.length">
                                    <dt class="col-sm-4">{{ $t('staff.teaching.classTeacher') }}</dt>
                                    <dd class="col-sm-8">{{ teaching.class_teacher_of.join(', ') }}</dd>
                                </template>
                                <template v-if="teaching.subjects.length">
                                    <dt class="col-sm-4">{{ $t('staff.teaching.subjects') }}</dt>
                                    <dd class="col-sm-8"><span v-for="(s, i) in teaching.subjects" :key="i" class="d-block">{{ s.subject }} · {{ s.section }}</span></dd>
                                </template>
                                <template v-if="teaching.batches.length">
                                    <dt class="col-sm-4">{{ $t('staff.teaching.tabs.batches') }}</dt>
                                    <dd class="col-sm-8">{{ teaching.batches.join(', ') }}</dd>
                                </template>
                                <dt class="col-sm-4">{{ $t('staff.teaching.periods') }}</dt>
                                <dd class="col-sm-8">{{ teaching.periods }}{{ teaching.periods_unknown ? '+' : '' }}</dd>
                            </dl>
                        </div>
                    </section>
                    <StaffSignInCard :staff-id="member.id" :staff-name="member.full_name" :read-only="member.status === 'relieved'" />
                    <StaffFinancialCard v-if="member.financial" :staff-id="member.id" :staff-name="member.full_name" :initial="member.financial" :read-only="member.status === 'relieved'" />
                    <StaffRecordsCards :staff-id="member.id" :staff-name="member.full_name" :read-only="member.status === 'relieved'" @changed="refresh" />
                    <section class="card mb-3" aria-labelledby="staff-personal">
                        <div class="card-body">
                            <h2 id="staff-personal" class="h5">{{ $t('staff.personal') }}</h2>
                            <dl class="row mb-0">
                                <template v-for="fact in personal" :key="fact.label">
                                    <dt class="col-sm-4">{{ fact.label }}</dt>
                                    <dd class="col-sm-8">{{ fact.value || '—' }}</dd>
                                </template>
                            </dl>
                        </div>
                    </section>
                </div>
            </div>
        </template>

        <AppModal :open="!!relieving" :title="relieving ? $t('staff.relieveTitle', { name: member.full_name }) : ''" @close="relieving = null">
            <template v-if="relieving">
                <p class="small text-body-secondary">{{ $t('staff.relieveHelp') }}</p>
                <DateField v-model="relieving.on" :label="$t('staff.relievedOn')" :error="relieving.errors.relieved_on" required />
                <TextField v-model="relieving.reason" :label="$t('staff.reason')" :maxlength="300" :error="relieving.errors.reason" required />
            </template>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="relieving = null">{{ $t('common.cancel') }}</button>
                <button type="button" class="btn btn-danger" :disabled="busy" @click="relieve">{{ $t('staff.relieve') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchCustomFields } from '@/api/customFields';
import { fetchStaffMember, fetchWorkload, relieveStaff } from '@/api/staff';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate, todayIso } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';
import StaffFinancialCard from '../components/StaffFinancialCard.vue';
import StaffRecordsCards from '../components/StaffRecordsCards.vue';
import StaffSignInCard from '../components/StaffSignInCard.vue';
import { formatMobile } from '../staff';

/** A member of staff's page (decision 100): the whole record, or the directory's part of it. */
export default {
    name: 'StaffMemberPage',
    components: { AppIcon, AppModal, DateField, ErrorState, LoadingState, PageHeader, StaffFinancialCard, StaffRecordsCards, StaffSignInCard, TextField },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return { member: null, customFields: [], teaching: null, error: null, relieving: null, busy: false };
    },
    computed: {
        canEdit() {
            return useSessionStore().can('staff.profile.edit');
        },
        canRelieve() {
            return useSessionStore().can('staff.profile.relieve');
        },
        subtitle() {
            const m = this.member;
            const designation = m.directory ? m.designation : m.designation?.name;
            const department = m.directory ? m.department : m.department?.name;
            return [designation, department].filter(Boolean).join(' · ') || null;
        },
        work() {
            const m = this.member;
            return [
                { label: this.$t('staff.type'), value: this.$t(`staff.types.${m.staff_type}`) },
                { label: this.$t('staff.classification'), value: m.classification ? this.$t(`staff.classifications.${m.classification}`) : null },
                { label: this.$t('staff.designation'), value: m.designation?.name },
                { label: this.$t('staff.department'), value: m.department?.name },
                { label: this.$t('staff.reportsTo'), value: m.reports_to?.name, link: m.reports_to ? { name: 'staff-member', params: { id: m.reports_to.id } } : null },
                { label: this.$t('staff.reportingToThem'), value: m.reports.map((r) => r.name).join(', ') },
                { label: this.$t('staff.joinedOn'), value: formatDate(m.joined_on) },
                { label: this.$t('staff.confirmedOn'), value: m.confirmed_on ? formatDate(m.confirmed_on) : null },
                { label: this.$t('staff.policeVerifiedOn'), value: m.police_verified_on ? formatDate(m.police_verified_on) : this.$t('staff.notYet') },
            ];
        },
        personal() {
            const m = this.member;
            const address = m.address ? [m.address.line, m.address.city, m.address.state_name, m.address.pin_code].filter(Boolean).join(', ') : null;
            return [
                { label: this.$t('staff.gender'), value: this.$t(`staff.genders.${m.gender}`) },
                { label: this.$t('staff.dateOfBirth'), value: m.date_of_birth ? formatDate(m.date_of_birth) : null },
                { label: this.$t('students.aadhaar'), value: m.aadhaar_last4 ? `XXXX-XXXX-${m.aadhaar_last4}` : null },
                { label: this.$t('staff.address'), value: address },
                ...this.customFields.filter((f) => ![null, undefined, ''].includes(m.custom_fields?.[f.key])).map((f) => ({ label: f.label, value: this.shown(f, m.custom_fields[f.key]) })),
            ];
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
        today: todayIso,
        async load() {
            this.error = null;
            this.member = null;
            try {
                const whole = useSessionStore().can('staff.profile.view');
                [this.member, this.customFields] = await Promise.all([fetchStaffMember(this.id), whole ? fetchCustomFields('staff') : Promise.resolve([])]);
                // This year's classes and subjects (decision 102), for working teachers.
                this.teaching = whole && this.member.staff_type === 'teaching' && this.member.status === 'active' ? (await fetchWorkload(null, this.id))[0] ?? null : null;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            }
        },
        /** A custom field's value in words. */
        shown(field, value) {
            if (field.type === 'yes_no') return value ? this.$t('students.yes') : this.$t('students.no');
            if (field.type === 'date') return formatDate(value);
            if (field.type === 'file') return this.$t('students.fileAttached');
            const label = (v) => field.options?.find((o) => o.value === v)?.label ?? v;
            if (field.type === 'choice') return label(value);
            if (field.type === 'multi_choice') return value.map(label).join(', ');
            return String(value);
        },
        /** A police verification certificate sets the date on the record. */
        async refresh() {
            this.member = await fetchStaffMember(this.id);
        },
        async relieve() {
            this.busy = true;
            this.relieving.errors = {};
            try {
                this.member = await relieveStaff(this.id, this.relieving.on, this.relieving.reason);
                notifySuccess(this.$t('staff.relieved', { name: this.member.full_name }));
                this.relieving = null;
            } catch (error) {
                const errors = error?.response?.data?.errors ?? {};
                this.relieving.errors = Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, v[0]]));
                if (!Object.keys(errors).length) this.relieving.errors = { reason: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>

<style scoped>
.vm-staff-photo {
    width: 8rem;
    height: 10rem;
    background: var(--bs-tertiary-bg);
}
</style>
