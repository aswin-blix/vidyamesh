<template>
    <div>
        <PageHeader :title="$t('audit.title')" :subtitle="$t('audit.intro')" />

        <DataTable
            :columns="columns"
            :rows="entries"
            :total="total"
            :page="query.page"
            :per-page="query.perPage"
            :loading="loading"
            :error="error"
            :caption="$t('audit.title')"
            storage-key="audit.log"
            @update:page="(page) => { query.page = page; load(); }"
            @retry="load"
        >
            <template #filters>
                <div class="vm-filter">
                    <label for="audit-person" class="form-label">{{ $t('audit.filters.person') }}</label>
                    <select id="audit-person" v-model="filters.user" class="form-select" @change="search">
                        <option value="">{{ $t('audit.filters.anyone') }}</option>
                        <option v-for="person in people" :key="person.id" :value="person.id">{{ person.name }}</option>
                    </select>
                </div>
                <div class="vm-filter">
                    <label for="audit-action" class="form-label">{{ $t('audit.filters.action') }}</label>
                    <select id="audit-action" v-model="filters.event" class="form-select" @change="search">
                        <option value="">{{ $t('audit.filters.anyAction') }}</option>
                        <option v-for="event in knownEvents" :key="event" :value="event">{{ eventLabel(event) }}</option>
                    </select>
                </div>
                <div class="vm-filter-date">
                    <DateField v-model="filters.from" :label="$t('audit.filters.from')" :max="filters.to || today" @update:model-value="search" />
                </div>
                <div class="vm-filter-date">
                    <DateField v-model="filters.to" :label="$t('audit.filters.to')" :min="filters.from" :max="today" @update:model-value="search" />
                </div>
                <button v-if="filtered" type="button" class="btn btn-link btn-sm align-self-end" @click="clearFilters">{{ $t('audit.filters.clear') }}</button>
            </template>
            <template #cell-occurred_at="{ value }">
                <span class="text-nowrap">{{ formatDateTime(value) }}</span>
            </template>
            <template #cell-user="{ row }">
                <template v-if="row.user">{{ row.user.name }}</template>
                <span v-else class="text-body-secondary">{{ $t('audit.system') }}</span>
                <small v-if="row.impersonator" class="d-block text-warning">{{ $t('audit.impersonatedBy', { name: row.impersonator.name }) }}</small>
            </template>
            <template #cell-event="{ value }">{{ eventLabel(value) }}</template>
            <template #cell-subject="{ row }">
                <template v-if="row.subject_type">
                    <small class="text-body-secondary d-block">{{ subjectLabel(row.subject_type) }}</small>
                    {{ row.subject_label || '—' }}
                </template>
            </template>
            <template #cell-school="{ row }">{{ row.school?.name || $t('audit.wholeOrganization') }}</template>
            <template #cell-details="{ row }">
                <button type="button" class="btn btn-outline-primary btn-sm" @click="open = row">{{ $t('audit.details') }}</button>
            </template>
            <template #empty>
                <EmptyState icon="history" :title="filtered ? $t('audit.noMatch') : $t('audit.empty')" />
            </template>
        </DataTable>

        <AppDrawer :open="open !== null" :title="open ? eventLabel(open.event) : ''" @close="open = null">
            <template v-if="open">
                <dl class="row small">
                    <dt class="col-4">{{ $t('audit.columns.when') }}</dt>
                    <dd class="col-8">{{ formatDateTime(open.occurred_at) }}</dd>
                    <dt class="col-4">{{ $t('audit.columns.person') }}</dt>
                    <dd class="col-8">
                        {{ open.user?.name || $t('audit.system') }}
                        <span v-if="open.impersonator" class="d-block text-warning">{{ $t('audit.impersonatedBy', { name: open.impersonator.name }) }}</span>
                    </dd>
                    <template v-if="open.subject_type">
                        <dt class="col-4">{{ $t('audit.columns.record') }}</dt>
                        <dd class="col-8">{{ subjectLabel(open.subject_type) }}: {{ open.subject_label || '—' }}</dd>
                    </template>
                    <template v-if="open.reason">
                        <dt class="col-4">{{ $t('audit.reason') }}</dt>
                        <dd class="col-8">{{ open.reason }}</dd>
                    </template>
                    <dt class="col-4">{{ $t('audit.ip') }}</dt>
                    <dd class="col-8 font-monospace">{{ open.ip || '—' }}</dd>
                    <dt class="col-4">{{ $t('audit.requestId') }}</dt>
                    <dd class="col-8 font-monospace text-break">{{ open.request_id || '—' }}</dd>
                </dl>

                <table v-if="changes.length" class="table table-sm align-top">
                    <caption class="caption-top fw-semibold text-body">{{ $t('audit.changes') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('audit.field') }}</th>
                            <th v-if="hasOld" scope="col">{{ $t('audit.before') }}</th>
                            <th v-if="hasNew" scope="col">{{ $t('audit.after') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="change in changes" :key="change.field">
                            <th scope="row" class="fw-normal">{{ fieldLabel(change.field) }}</th>
                            <td v-if="hasOld">{{ show(change.before) }}</td>
                            <td v-if="hasNew">{{ show(change.after) }}</td>
                        </tr>
                    </tbody>
                </table>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { fetchAuditLog, fetchAuditPeople } from '@/api/audit';
import { errorMessage } from '@/api/client';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import DateField from '@/components/form/DateField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatDateTime, todayIso } from '@/utils/format';

/** The events the screen knows how to name. Others are shown as they are logged. */
const KNOWN_EVENTS = [
    'role.created', 'role.updated', 'role.deleted', 'member.roles_changed',
    'number_series.updated', 'number_series.advanced',
    'approval.requested', 'approval.approved', 'approval.rejected', 'approval.cancelled', 'approval.expired', 'approval.escalated',
    'approval_workflow.updated', 'approval_delegation.created', 'approval_delegation.deleted',
    'custom_field.created', 'custom_field.updated',
    'file.infected',
    'document_template.created', 'document_template.updated', 'generated_document.created', 'generated_document.updated', 'document.printed',
    'organization.created', 'organization.updated', 'organization.status_changed', 'school.created', 'school.updated',
    'domain.added', 'domain.verified', 'domain.made_primary', 'domain.removed',
];
const HIDDEN = '[hidden]';

/** Who changed what, and when, in this school or organization. */
export default {
    name: 'AuditLogPage',
    components: { AppDrawer, DataTable, DateField, EmptyState, PageHeader },
    data() {
        return {
            entries: [],
            total: 0,
            loading: true,
            error: null,
            people: [],
            scope: null,
            query: { page: 1, perPage: 50 },
            filters: { user: '', event: '', from: null, to: null },
            open: null,
            knownEvents: KNOWN_EVENTS,
            today: todayIso(),
        };
    },
    computed: {
        columns() {
            return [
                { key: 'occurred_at', label: this.$t('audit.columns.when'), required: true },
                { key: 'user', label: this.$t('audit.columns.person') },
                { key: 'event', label: this.$t('audit.columns.action'), required: true },
                { key: 'subject', label: this.$t('audit.columns.record') },
                ...(this.scope === 'organization' ? [{ key: 'school', label: this.$t('audit.columns.school') }] : []),
                { key: 'details', label: this.$t('audit.details'), align: 'end', required: true },
            ];
        },
        filtered() {
            return Boolean(this.filters.user || this.filters.event || this.filters.from || this.filters.to);
        },
        changes() {
            if (!this.open) return [];
            const before = this.open.old_values || {};
            const after = this.open.new_values || {};
            return [...new Set([...Object.keys(before), ...Object.keys(after)])]
                .map((field) => ({ field, before: before[field], after: after[field] }));
        },
        hasOld() {
            return Boolean(this.open?.old_values);
        },
        hasNew() {
            return Boolean(this.open?.new_values);
        },
    },
    async created() {
        try {
            this.scope = (await useSessionStore().loadWorkspace()).scope;
            this.people = (await fetchAuditPeople()).data;
        } catch {
            // The filter of people is a convenience; the log itself still loads.
        }
        await this.load();
    },
    methods: {
        formatDateTime,

        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchAuditLog({ ...this.query, ...this.filters });
                this.entries = result.data;
                this.total = result.meta.total;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },

        search() {
            this.query.page = 1;
            this.load();
        },

        clearFilters() {
            this.filters = { user: '', event: '', from: null, to: null };
            this.search();
        },

        eventLabel(event) {
            const key = `audit.events.${event.replace(/\./g, '_')}`;
            return this.$te(key) ? this.$t(key) : event;
        },

        subjectLabel(type) {
            const key = `audit.subjects.${type}`;
            return this.$te(key) ? this.$t(key) : type;
        },

        fieldLabel(field) {
            const key = `audit.fields.${field}`;
            return this.$te(key) ? this.$t(key) : field;
        },

        show(value) {
            if (value === undefined || value === null || value === '') return '—';
            if (value === HIDDEN) return this.$t('audit.hidden');
            if (typeof value === 'boolean') return value ? this.$t('audit.yes') : this.$t('audit.no');
            if (Array.isArray(value)) return value.length ? value.join(', ') : this.$t('audit.none');
            if (typeof value === 'object') return JSON.stringify(value);
            return String(value);
        },
    },
};
</script>
