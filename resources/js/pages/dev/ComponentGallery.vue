<template>
    <div>
        <PageHeader :title="$t('gallery.title')" :subtitle="$t('gallery.intro')" />
        <div class="alert alert-info small" role="note">{{ $t('gallery.sampleNote') }}</div>

        <nav class="mb-4" :aria-label="$t('gallery.contents')">
            <ul class="nav nav-pills small flex-wrap gap-1">
                <li v-for="section in sections" :key="section" class="nav-item">
                    <a class="nav-link py-1" :href="`#g-${section}`">{{ $t(`gallery.sections.${section}`) }}</a>
                </li>
            </ul>
        </nav>

        <!-- Page layout -->
        <GallerySection id="g-layout" :title="$t('gallery.sections.layout')" usage="<PageHeader title subtitle><template #actions/></PageHeader> · <StatCard label value hint tone to loading />">
            <PageHeader title="Class 6 A" subtitle="38 students · Class teacher: Divya Natarajan">
                <template #actions><button type="button" class="btn btn-primary btn-sm" @click="toastSuccess">{{ $t('gallery.demo.primary') }}</button></template>
            </PageHeader>
            <div class="row row-cols-1 row-cols-md-4 g-3">
                <div class="col"><StatCard label="Present today" value="412" hint="of 438" tone="success" /></div>
                <div class="col"><StatCard label="Fees due this week" :value="formatInr('184500.00')" tone="warning" /></div>
                <div class="col"><StatCard label="Overdue" value="7" tone="danger" /></div>
                <div class="col"><StatCard label="Loading" loading /></div>
            </div>
        </GallerySection>

        <!-- States -->
        <GallerySection id="g-states" :title="$t('gallery.sections.states')" usage="<LoadingState :rows /> · <EmptyState title text icon /> · <ErrorState message @retry /> · <NoPermission />">
            <div class="row row-cols-1 row-cols-lg-2 g-3">
                <div class="col"><div class="card card-body"><LoadingState :rows="3" /></div></div>
                <div class="col"><div class="card card-body"><EmptyState title="No homework yet" text="Homework you set will appear here." /></div></div>
                <div class="col"><div class="card card-body"><ErrorState message="The list could not be loaded." @retry="toastSuccess" /></div></div>
                <div class="col"><div class="card card-body"><NoPermission /></div></div>
            </div>
        </GallerySection>

        <!-- Overlays -->
        <GallerySection id="g-overlays" :title="$t('gallery.sections.overlays')" usage="confirmAction({ title, message, confirmLabel, danger }) · <AppModal :open title @close> · <AppDrawer :open title @close> · notifySuccess / notifyError">
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline-danger btn-sm" @click="askConfirm">{{ $t('gallery.demo.confirm') }}</button>
                <button type="button" class="btn btn-outline-primary btn-sm" @click="modalOpen = true">{{ $t('gallery.demo.modal') }}</button>
                <button type="button" class="btn btn-outline-primary btn-sm" @click="drawerOpen = true">{{ $t('gallery.demo.drawer') }}</button>
                <button type="button" class="btn btn-outline-success btn-sm" @click="toastSuccess">{{ $t('gallery.demo.toastSuccess') }}</button>
                <button type="button" class="btn btn-outline-danger btn-sm" @click="toastError">{{ $t('gallery.demo.toastError') }}</button>
                <AppDropdown :aria-label="$t('gallery.demo.dropdown')">
                    <template #button>{{ $t('gallery.demo.dropdown') }} <AppIcon name="chevronDown" /></template>
                    <button type="button" class="dropdown-item" @click="toastSuccess">Print ID card</button>
                    <button type="button" class="dropdown-item" @click="toastSuccess">Send SMS to parent</button>
                </AppDropdown>
            </div>
            <p v-if="confirmResult !== null" class="small mt-2 mb-0" role="status">{{ $t('gallery.demo.answer', { answer: confirmResult ? $t('common.confirm') : $t('common.cancel') }) }}</p>
            <AppModal :open="modalOpen" title="Mark Arjun as absent?" @close="modalOpen = false">
                <p class="mb-0">A message will be sent to the parent's mobile number ending 3210.</p>
                <template #footer>
                    <button type="button" class="btn btn-primary btn-sm" @click="modalOpen = false">{{ $t('common.confirm') }}</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="modalOpen = false">{{ $t('common.cancel') }}</button>
                </template>
            </AppModal>
            <AppDrawer :open="drawerOpen" title="Arjun Venkatesan · 6 A" @close="drawerOpen = false">
                <dl class="mb-0">
                    <dt>Admission number</dt><dd>SVC/2024/0412</dd>
                    <dt>Parent</dt><dd>Venkatesan Ramalingam · +91 98400 13210</dd>
                    <dt>Address</dt><dd class="mb-0">14, 2nd Cross Street, Anna Nagar, Chennai 600040</dd>
                </dl>
            </AppDrawer>
        </GallerySection>

        <!-- Tabs -->
        <GallerySection id="g-tabs" :title="$t('gallery.sections.tabs')" usage="<AppTabs v-model :tabs=&quot;[{ key, label }]&quot;><template #key /></AppTabs>">
            <AppTabs v-model="tab" :tabs="[{ key: 'profile', label: 'Profile' }, { key: 'fees', label: 'Fees' }, { key: 'attendance', label: 'Attendance' }]">
                <template #profile><p class="mb-0">Arrow keys move between tabs.</p></template>
                <template #fees><p class="mb-0">Term 2 fee: {{ formatInr('24750.00') }}</p></template>
                <template #attendance><p class="mb-0">92% this term.</p></template>
            </AppTabs>
        </GallerySection>

        <!-- Forms -->
        <GallerySection id="g-forms" :title="$t('gallery.sections.forms')" usage="<TextField v-model label error hint /> · <SelectField :options=&quot;[{ value, label }]&quot; /> · <DateField v-model(ISO) min max /> · <InrField v-model(decimal string) max /> · <FileUploader v-model accept max-bytes multiple /> · <FormErrors :errors />">
            <form class="row g-3" novalidate @submit.prevent="submitForm">
                <div class="col-12"><FormErrors :errors="formErrors" /></div>
                <div class="col-md-6"><TextField v-model="form.name" label="Student name" required :error="formErrors.name?.[0]" autocomplete="off" /></div>
                <div class="col-md-6">
                    <SelectField v-model="form.section" label="Class and section" placeholder="Choose" :options="[{ value: '6A', label: '6 A' }, { value: '6B', label: '6 B' }, { value: '7A', label: '7 A' }]" />
                </div>
                <div class="col-md-6"><DateField v-model="form.dob" label="Date of birth" :max="today" hint="DD/MM/YYYY" required /></div>
                <div class="col-md-6"><InrField v-model="form.amount" label="Concession" max="50000.00" hint="Up to ₹50,000" /></div>
                <div class="col-12"><FileUploader v-model="form.files" label="Transfer certificate" accept=".pdf,.jpg,.png" :max-bytes="2 * 1024 * 1024" /></div>
                <div class="col-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm">{{ $t('gallery.demo.validate') }}</button>
                </div>
                <div class="col-12">
                    <pre class="small bg-light border rounded p-2 mb-0">{{ formPreview }}</pre>
                </div>
            </form>
        </GallerySection>

        <!-- Data table -->
        <GallerySection id="g-customFields" :title="$t('gallery.sections.customFields')" usage="<CustomFieldInputs v-model=&quot;record.custom_fields&quot; :fields=&quot;fetchCustomFields(entity)&quot; entity :errors />">
            <CustomFieldInputs v-model="customValues" :fields="customFieldSamples" entity="gallery" :errors="customErrors" />
            <pre class="small bg-body-tertiary p-2 rounded mb-0" aria-live="polite">{{ JSON.stringify(customValues) }}</pre>
        </GallerySection>

        <GallerySection id="g-table" :title="$t('gallery.sections.table')" usage="<DataTable :columns :rows :total :page :per-page :sort :loading :error caption selectable exportable storage-key @update:page @update:sort @export> + #filters #bulk-actions #cell-key #empty">
            <DataTable
                :columns="tableColumns"
                :rows="pageRows"
                :total="filteredRows.length"
                :page="table.page"
                :per-page="table.perPage"
                :sort="table.sort"
                :loading="table.loading"
                caption="Sample students"
                selectable
                exportable
                storage-key="gallery.students"
                @update:page="(p) => (table.page = p)"
                @update:sort="(s) => { table.sort = s; table.page = 1; }"
                @export="toastSuccess"
            >
                <template #filters>
                    <input v-model="table.search" type="search" class="form-control form-control-sm" style="max-width: 16rem" placeholder="Search by name" aria-label="Search by name" @input="table.page = 1">
                    <button type="button" class="btn btn-light btn-sm" @click="table.loading = !table.loading">{{ $t('gallery.demo.toggleLoading') }}</button>
                </template>
                <template #bulk-actions="{ selected, clear }">
                    <button type="button" class="btn btn-outline-primary btn-sm" @click="toastSuccess(); clear()">Send SMS ({{ selected.length }})</button>
                </template>
                <template #cell-status="{ value }">
                    <span class="badge" :class="value === 'Paid' ? 'text-bg-success' : 'text-bg-warning'">{{ value }}</span>
                </template>
            </DataTable>
        </GallerySection>

        <!-- Charts -->
        <GallerySection id="g-charts" :title="$t('gallery.sections.charts')" usage="<ChartWrapper title type(bar|line|area|donut) :series=&quot;[{ name, data }]&quot; :categories summary />">
            <div class="row row-cols-1 row-cols-lg-2 g-3">
                <div class="col">
                    <ChartWrapper title="Attendance by class" type="bar" :series="[{ name: 'Present %', data: [94, 91, 88, 96, 90] }]" :categories="['6 A', '6 B', '7 A', '7 B', '8 A']" />
                </div>
                <div class="col">
                    <ChartWrapper title="Fee collection" type="donut" :series="[{ name: 'Students', data: [312, 98, 28] }]" :categories="['Paid', 'Part paid', 'Not paid']" />
                </div>
            </div>
        </GallerySection>

        <!-- Formatting -->
        <GallerySection id="g-format" :title="$t('gallery.sections.format')" usage="formatInr('1234567.50') · formatNumber · formatDate('2026-06-01') · formatDateTime(iso) · formatBytes">
            <ul class="mb-0">
                <li><code>formatInr('1234567.50')</code> → {{ formatInr('1234567.50') }}</li>
                <li><code>formatNumber(1234567)</code> → {{ formatNumber(1234567) }}</li>
                <li><code>formatDate('2026-06-01')</code> → {{ formatDate('2026-06-01') }}</li>
                <li><code>formatDateTime('2026-06-01T04:30:00Z')</code> → {{ formatDateTime('2026-06-01T04:30:00Z') }}</li>
                <li><code>formatBytes(2621440)</code> → {{ formatBytes(2621440) }}</li>
            </ul>
        </GallerySection>

        <!-- Icons -->
        <GallerySection id="g-icons" :title="$t('gallery.sections.icons')" usage="<AppIcon name />">
            <ul class="list-unstyled d-flex flex-wrap gap-3 mb-0">
                <li v-for="icon in icons" :key="icon" class="text-center small" style="width: 5.5rem">
                    <AppIcon :name="icon" class="fs-4" /><br><code>{{ icon }}</code>
                </li>
            </ul>
        </GallerySection>
    </div>
</template>

<script>
import ChartWrapper from '@/components/charts/ChartWrapper.vue';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import NoPermission from '@/components/feedback/NoPermission.vue';
import CustomFieldInputs from '@/components/form/CustomFieldInputs.vue';
import DateField from '@/components/form/DateField.vue';
import FileUploader from '@/components/form/FileUploader.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import InrField from '@/components/form/InrField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppModal from '@/components/layout/AppModal.vue';
import AppTabs from '@/components/layout/AppTabs.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import StatCard from '@/components/layout/StatCard.vue';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppIcon, { ICON_NAMES } from '@/components/ui/AppIcon.vue';
import { confirmAction } from '@/utils/confirm';
import { formatBytes, formatDate, formatDateTime, formatInr, formatNumber, todayIso } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import GallerySection from './GallerySection.vue';

const FIRST = ['Arjun', 'Kavya', 'Meenakshi', 'Harish', 'Divya', 'Sanjay', 'Lakshmi', 'Pranav', 'Nandini', 'Vignesh', 'Aishwarya', 'Karthik', 'Swetha', 'Rahul', 'Ananya'];
const LAST = ['Venkatesan', 'Subramanian', 'Krishnan', 'Natarajan', 'Raman', 'Pillai', 'Iyer', 'Sundaram'];

/**
 * Every shared component, with the props it takes. Shown only on a developer's
 * machine (feature `gallery`); the data here is made up and says so.
 */
export default {
    name: 'ComponentGallery',
    components: {
        AppDrawer, AppDropdown, AppIcon, AppModal, AppTabs, ChartWrapper, CustomFieldInputs, DataTable, DateField, EmptyState, ErrorState,
        FileUploader, FormErrors, GallerySection, InrField, LoadingState, NoPermission, PageHeader, SelectField, StatCard, TextField,
    },
    data() {
        const rows = Array.from({ length: 63 }, (_, i) => ({
            id: i + 1,
            name: `${FIRST[i % FIRST.length]} ${LAST[(i * 7) % LAST.length]}`,
            section: ['6 A', '6 B', '7 A', '7 B'][i % 4],
            due: ((i * 1375) % 18000).toFixed(2),
            status: i % 3 === 0 ? 'Due' : 'Paid',
        }));
        return {
            sections: ['layout', 'states', 'overlays', 'tabs', 'forms', 'customFields', 'table', 'charts', 'format', 'icons'],
            icons: ICON_NAMES,
            // File fields upload into the entity's own category, so they are left out of this sample.
            customFieldSamples: [
                { key: 'house', label: 'House', label_local: 'இல்லம்', type: 'choice', is_required: true, archived: false, options: [{ value: 'bharathi', label: 'Bharathi', label_local: 'பாரதி' }, { value: 'tagore', label: 'Tagore', label_local: 'தாகூர்' }] },
                { key: 'bus_stop', label: 'Bus stop', label_local: null, type: 'text', is_required: false, archived: false, options: null },
                { key: 'distance_km', label: 'Distance from school (km)', label_local: null, type: 'number', is_required: false, archived: false, options: null },
                { key: 'baptism_on', label: 'Date of baptism', label_local: null, type: 'date', is_required: false, archived: false, options: null },
                { key: 'uses_bus', label: 'Uses the school bus', label_local: null, type: 'yes_no', is_required: false, archived: false, options: null },
                { key: 'clubs', label: 'Clubs', label_local: null, type: 'multi_choice', is_required: false, archived: false, options: [{ value: 'eco', label: 'Eco club', label_local: null }, { value: 'chess', label: 'Chess', label_local: null }, { value: 'robotics', label: 'Robotics', label_local: null }] },
                { key: 'remarks', label: 'Remarks', label_local: null, type: 'long_text', is_required: false, archived: false, options: null },
            ],
            customValues: { house: 'tagore', bus_stop: 'Anna Nagar West' },
            customErrors: { 'custom_fields.distance_km': ['Distance from school (km) must be a number.'] },
            modalOpen: false,
            drawerOpen: false,
            confirmResult: null,
            tab: 'profile',
            today: todayIso(),
            form: { name: '', section: '', dob: null, amount: null, files: [] },
            formErrors: {},
            rows,
            table: { page: 1, perPage: 10, sort: { key: 'name', direction: 'asc' }, search: '', loading: false },
        };
    },
    computed: {
        formPreview() {
            const { files, ...rest } = this.form;
            return JSON.stringify({ ...rest, files: files.map((f) => f.name) }, null, 2);
        },
        tableColumns() {
            return [
                { key: 'name', label: 'Name', sortable: true, required: true },
                { key: 'section', label: 'Class', sortable: true },
                { key: 'due', label: 'Due', sortable: true, align: 'end', format: (v) => formatInr(v) },
                { key: 'status', label: 'Status' },
                { key: 'id', label: 'Roll no.', hidden: true },
            ];
        },
        filteredRows() {
            const term = this.table.search.trim().toLowerCase();
            const { key, direction } = this.table.sort;
            const sign = direction === 'asc' ? 1 : -1;
            return this.rows
                .filter((r) => !term || r.name.toLowerCase().includes(term))
                .sort((a, b) => (key === 'due' ? (Number(a.due) - Number(b.due)) : String(a[key]).localeCompare(String(b[key]))) * sign);
        },
        pageRows() {
            const start = (this.table.page - 1) * this.table.perPage;
            return this.filteredRows.slice(start, start + this.table.perPage);
        },
    },
    methods: {
        formatBytes,
        formatDate,
        formatDateTime,
        formatInr,
        formatNumber,
        toastSuccess() {
            notifySuccess(this.$t('gallery.demo.toastSuccessText'));
        },
        toastError() {
            notifyError(this.$t('gallery.demo.toastErrorText'));
        },
        async askConfirm() {
            this.confirmResult = await confirmAction({
                title: 'Cancel this receipt?',
                message: 'Receipt R-2026-00412 for ₹12,500 will be cancelled and a reversal recorded. This cannot be undone.',
                confirmLabel: 'Cancel receipt',
                danger: true,
            });
        },
        submitForm() {
            const errors = {};
            if (!this.form.name.trim()) errors.name = ['Enter the student\'s name.'];
            if (!this.form.dob) errors.dob = ['Enter the date of birth.'];
            this.formErrors = errors;
            if (!Object.keys(errors).length) this.toastSuccess();
        },
    },
};
</script>
