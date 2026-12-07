<template>
    <div>
        <PageHeader :title="$t('staff.mine.title')" :subtitle="record ? [record.designation?.name, record.department?.name].filter(Boolean).join(' · ') : null" />
        <LoadingState v-if="loading" :rows="4" />
        <EmptyState v-else-if="missing" icon="user" :title="$t('staff.mine.none')" />
        <ErrorState v-else-if="!record" :message="error" @retry="load" />
        <div v-else class="row g-3">
            <div class="col-lg-4">
                <section class="card" aria-labelledby="mine-summary">
                    <div class="card-body">
                        <h2 id="mine-summary" class="visually-hidden">{{ $t('staff.summary') }}</h2>
                        <img v-if="record.photo?.url" :src="record.photo.url" :alt="$t('students.photoOf', { name: record.full_name })" class="rounded mb-3 vm-mine-photo">
                        <p class="fw-semibold mb-1">{{ record.full_name }}</p>
                        <dl class="mb-0">
                            <dt>{{ $t('staff.employeeCode') }}</dt>
                            <dd>{{ record.employee_code }}</dd>
                            <dt>{{ $t('staff.joinedOn') }}</dt>
                            <dd>{{ formatDate(record.joined_on) }}</dd>
                        </dl>
                    </div>
                </section>
            </div>
            <div class="col-lg-8">
                <section v-if="record.teaching" class="card mb-3" aria-labelledby="mine-teaching">
                    <div class="card-body">
                        <h2 id="mine-teaching" class="h5">{{ $t('staff.teaching.thisYear') }}</h2>
                        <dl class="row mb-0">
                            <dt class="col-sm-4">{{ $t('staff.teaching.classTeacher') }}</dt>
                            <dd class="col-sm-8">{{ record.teaching.class_teacher_of.join(', ') || '—' }}</dd>
                            <dt class="col-sm-4">{{ $t('staff.teaching.subjects') }}</dt>
                            <dd class="col-sm-8">
                                <span v-for="(s, i) in record.teaching.subjects" :key="i" class="d-block">{{ s.subject }} · {{ s.section }}</span>
                                <template v-if="!record.teaching.subjects.length">—</template>
                            </dd>
                            <template v-if="record.teaching.batches.length">
                                <dt class="col-sm-4">{{ $t('staff.teaching.tabs.batches') }}</dt>
                                <dd class="col-sm-8">{{ record.teaching.batches.join(', ') }}</dd>
                            </template>
                        </dl>
                        <router-link v-if="canSeeStudents" :to="{ name: 'students' }" class="btn btn-outline-primary btn-sm mt-3">{{ $t('staff.mine.students') }}</router-link>
                    </div>
                </section>
                <section class="card mb-3" aria-labelledby="mine-details">
                    <div class="card-body">
                        <h2 id="mine-details" class="h5">{{ $t('staff.personal') }}</h2>
                        <dl class="row mb-0">
                            <dt class="col-sm-4">{{ $t('staff.mobile') }}</dt>
                            <dd class="col-sm-8">{{ record.mobile ? formatMobile(record.mobile) : '—' }}</dd>
                            <dt class="col-sm-4">{{ $t('staff.email') }}</dt>
                            <dd class="col-sm-8">{{ record.email || '—' }}</dd>
                            <dt class="col-sm-4">{{ $t('staff.classification') }}</dt>
                            <dd class="col-sm-8">{{ record.classification ? $t(`staff.classifications.${record.classification}`) : '—' }}</dd>
                            <dt class="col-sm-4">{{ $t('staff.policeVerifiedOn') }}</dt>
                            <dd class="col-sm-8">{{ record.police_verified_on ? formatDate(record.police_verified_on) : $t('staff.notYet') }}</dd>
                        </dl>
                        <p class="small text-body-secondary mt-3 mb-0">{{ $t('staff.mine.changes') }}</p>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchMyStaffRecord } from '@/api/staff';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate } from '@/utils/format';
import { formatMobile } from '../staff';

/** The signed-in person's own staff record and this year's teaching (decision 103). */
export default {
    name: 'MyStaffRecordPage',
    components: { EmptyState, ErrorState, LoadingState, PageHeader },
    data() {
        return { record: null, loading: true, missing: false, error: null };
    },
    computed: {
        canSeeStudents() {
            return useSessionStore().can(['students.profile.view', 'students.own.view']);
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        formatMobile,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.record = await fetchMyStaffRecord();
            } catch (error) {
                if (error.response?.status === 404) this.missing = true;
                else this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>

<style scoped>
.vm-mine-photo {
    width: 8rem;
    height: 10rem;
    object-fit: cover;
}
</style>
