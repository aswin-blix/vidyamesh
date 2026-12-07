<template>
    <div>
        <PageHeader :title="$t('students.tc.registerTitle')" :subtitle="$t('students.tc.registerIntro')">
            <template #actions>
                <router-link v-can="'students.registers.print'" :to="{ name: 'registers' }" class="btn btn-outline-primary">{{ $t('students.tc.printRegister') }}</router-link>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="page"
            :per-page="50"
            :loading="loading"
            :error="error"
            :caption="$t('students.tc.registerTitle')"
            storage-key="students.tc-register"
            @update:page="(p) => { page = p; load(); }"
            @retry="load"
        >
            <template #filters>
                <div class="vm-filter">
                    <label for="tc-search" class="form-label">{{ $t('students.tc.search') }}</label>
                    <input id="tc-search" v-model="search" type="search" class="form-control" :placeholder="$t('students.tc.searchHint')" @input="searchSoon">
                </div>
                <div class="vm-filter">
                    <SelectField v-model="showing" :label="$t('students.tc.showing')" :options="showingOptions" @update:model-value="reload" />
                </div>
            </template>
            <template #cell-tc_no="{ value }">{{ value ?? '—' }}</template>
            <template #cell-student="{ row }">
                <router-link :to="{ name: 'student', params: { id: row.student.id } }">{{ row.student.name }}</router-link>
                <span class="d-block small text-body-secondary">{{ row.student.admission_no }}</span>
            </template>
            <template #cell-last_attended_on="{ value }">{{ formatDate(value) }}</template>
            <template #cell-issued_on="{ value }">{{ value ? formatDate(value) : '—' }}</template>
            <template #cell-status="{ row }">
                <span>{{ $t(`students.tc.statuses.${row.status}`) }}</span>
                <span v-if="row.cancel_reason" class="d-block small text-body-secondary">{{ row.cancel_reason }}</span>
            </template>
            <template #cell-document_id="{ row }">
                <a v-if="row.document_id" :href="pdfUrl(row.document_id)" target="_blank" rel="noopener">{{ $t('students.tc.open', { number: row.tc_no }) }}</a>
                <template v-else>—</template>
            </template>
            <template #empty>
                <EmptyState icon="file" :title="search ? $t('students.tc.noMatch') : $t('students.tc.registerEmpty')" />
            </template>
        </DataTable>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchTcRegister, tcPdfUrl } from '@/api/students';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import SelectField from '@/components/form/SelectField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { formatDate } from '@/utils/format';

/**
 * The TC register (decision 107): every transfer certificate issued, by number, with those
 * cancelled and why; and, when asked, those waiting for approval or not issued.
 */
export default {
    name: 'TransferCertificatesPage',
    components: { DataTable, EmptyState, PageHeader, SelectField },
    data() {
        return { rows: [], total: 0, page: 1, search: '', showing: 'register', loading: false, error: null, timer: null };
    },
    computed: {
        columns() {
            return [
                { key: 'tc_no', label: this.$t('students.tc.number'), required: true },
                { key: 'student', label: this.$t('students.tc.student'), required: true },
                { key: 'class', label: this.$t('students.tc.class') },
                { key: 'last_attended_on', label: this.$t('students.tc.lastDay') },
                { key: 'reason', label: this.$t('students.tc.reason'), hidden: true },
                { key: 'issued_on', label: this.$t('students.tc.issued') },
                { key: 'status', label: this.$t('students.tc.status') },
                { key: 'document_id', label: this.$t('students.tc.pdf') },
            ];
        },
        showingOptions() {
            return ['register', 'pending', 'refused', 'all'].map((s) => ({ value: s, label: this.$t(`students.tc.showings.${s}`) }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        pdfUrl: tcPdfUrl,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const answer = await fetchTcRegister({ status: this.showing, search: this.search || undefined, page: this.page });
                this.rows = answer.data;
                this.total = answer.meta.total;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        reload() {
            this.page = 1;
            this.load();
        },
        searchSoon() {
            clearTimeout(this.timer);
            this.timer = setTimeout(this.reload, 300);
        },
    },
};
</script>
