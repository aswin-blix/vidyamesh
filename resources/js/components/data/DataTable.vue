<template>
    <div class="card">
        <div class="card-body d-flex flex-wrap align-items-center gap-2 py-2 border-bottom">
            <div class="flex-grow-1 d-flex flex-wrap align-items-end gap-2">
                <slot name="filters" />
            </div>
            <template v-if="selectable && selected.length">
                <span class="small text-body-secondary">{{ $t('table.selected', { count: selected.length }) }}</span>
                <slot name="bulk-actions" :selected="selected" :clear="clearSelection" />
            </template>
            <button v-if="exportable" type="button" class="btn btn-light btn-sm" :disabled="loading || total === 0" @click="$emit('export')">
                <AppIcon name="download" /> {{ $t('table.export') }}
            </button>
            <AppDropdown :aria-label="$t('table.columns')" end>
                <template #button><AppIcon name="columns" /> <span class="d-none d-md-inline">{{ $t('table.columns') }}</span></template>
                <div data-keep-open class="px-3 py-1">
                    <div v-for="column in columns" :key="column.key" class="form-check">
                        <input
                            :id="`${id}-col-${column.key}`"
                            class="form-check-input"
                            type="checkbox"
                            :checked="!hidden.includes(column.key)"
                            :disabled="column.required"
                            @change="toggleColumn(column.key)"
                        >
                        <label class="form-check-label" :for="`${id}-col-${column.key}`">{{ column.label }}</label>
                    </div>
                </div>
            </AppDropdown>
        </div>

        <div v-if="error" class="card-body"><ErrorState :message="error" @retry="$emit('retry')" /></div>
        <div v-else class="table-responsive">
            <table class="table vm-table align-middle mb-0" :aria-busy="loading">
                <caption class="visually-hidden">{{ caption }}</caption>
                <thead>
                    <tr>
                        <th v-if="selectable" scope="col" style="width: 2.5rem">
                            <input
                                class="form-check-input"
                                type="checkbox"
                                :checked="allSelected"
                                :indeterminate="someSelected"
                                :aria-label="$t('table.selectAll')"
                                @change="toggleAll"
                            >
                        </th>
                        <th
                            v-for="column in visibleColumns"
                            :key="column.key"
                            scope="col"
                            :class="column.align === 'end' ? 'text-end' : ''"
                            :aria-sort="ariaSort(column)"
                        >
                            <button v-if="column.sortable" type="button" class="vm-sort" @click="sortBy(column)">
                                {{ column.label }}
                                <AppIcon :name="sortIcon(column)" />
                            </button>
                            <template v-else>{{ column.label }}</template>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <template v-if="loading && !rows.length">
                        <tr v-for="n in 5" :key="`s${n}`">
                            <td v-if="selectable" />
                            <td v-for="column in visibleColumns" :key="column.key"><span class="vm-skeleton" /></td>
                        </tr>
                    </template>
                    <tr v-else-if="!rows.length">
                        <td :colspan="visibleColumns.length + (selectable ? 1 : 0)">
                            <slot name="empty"><EmptyState :title="$t('table.empty')" /></slot>
                        </td>
                    </tr>
                    <tr v-for="row in rows" v-else :key="row[rowKey]" :class="{ 'table-active': selected.includes(row[rowKey]) }">
                        <td v-if="selectable">
                            <input
                                class="form-check-input"
                                type="checkbox"
                                :checked="selected.includes(row[rowKey])"
                                :aria-label="$t('table.selectRow', { name: row[labelKey] ?? row[rowKey] })"
                                @change="toggleRow(row[rowKey])"
                            >
                        </td>
                        <td v-for="column in visibleColumns" :key="column.key" :class="column.align === 'end' ? 'text-end' : ''">
                            <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">
                                {{ column.format ? column.format(row[column.key], row) : row[column.key] }}
                            </slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="!error && total > 0" class="card-body py-2 border-top">
            <PaginationBar :page="page" :per-page="perPage" :total="total" @update:page="$emit('update:page', $event)" />
        </div>
    </div>
</template>

<script>
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import PaginationBar from './PaginationBar.vue';

let counter = 0;

/**
 * A table of server-side data. The page owns the query: it listens for
 * update:page and update:sort, fetches, and passes rows and total back.
 *
 * columns: [{ key, label, sortable?, align?: 'end', format?(value, row), required?, hidden? }]
 * Slots: filters, bulk-actions ({ selected, clear }), cell-<key> ({ row, value }), empty.
 */
export default {
    name: 'DataTable',
    components: { AppDropdown, AppIcon, EmptyState, ErrorState, PaginationBar },
    props: {
        columns: { type: Array, required: true },
        rows: { type: Array, required: true },
        total: { type: Number, default: 0 },
        page: { type: Number, default: 1 },
        perPage: { type: Number, default: 50 },
        /** { key, direction: 'asc'|'desc' } */
        sort: { type: Object, default: null },
        loading: { type: Boolean, default: false },
        error: { type: String, default: null },
        caption: { type: String, required: true },
        rowKey: { type: String, default: 'id' },
        labelKey: { type: String, default: 'name' },
        selectable: { type: Boolean, default: false },
        exportable: { type: Boolean, default: false },
        /** Remembers the chosen columns in this browser under this name. */
        storageKey: { type: String, default: null },
    },
    emits: ['update:page', 'update:sort', 'update:selection', 'export', 'retry'],
    data() {
        counter += 1;
        return { id: `vm-table-${counter}`, selected: [], hidden: this.initialHidden() };
    },
    computed: {
        visibleColumns() {
            return this.columns.filter((c) => !this.hidden.includes(c.key));
        },
        allSelected() {
            return this.rows.length > 0 && this.rows.every((r) => this.selected.includes(r[this.rowKey]));
        },
        someSelected() {
            return this.selected.length > 0 && !this.allSelected;
        },
    },
    watch: {
        rows() {
            // A new page or filter starts with nothing selected.
            this.clearSelection();
        },
    },
    methods: {
        initialHidden() {
            const saved = this.storageKey ? window.localStorage.getItem(`vidyamesh.columns.${this.storageKey}`) : null;
            if (saved) {
                try { return JSON.parse(saved); } catch { /* fall through to defaults */ }
            }
            return this.columns.filter((c) => c.hidden).map((c) => c.key);
        },
        toggleColumn(key) {
            this.hidden = this.hidden.includes(key) ? this.hidden.filter((k) => k !== key) : [...this.hidden, key];
            if (this.storageKey) window.localStorage.setItem(`vidyamesh.columns.${this.storageKey}`, JSON.stringify(this.hidden));
        },
        sortBy(column) {
            const direction = this.sort?.key === column.key && this.sort.direction === 'asc' ? 'desc' : 'asc';
            this.$emit('update:sort', { key: column.key, direction });
        },
        sortIcon(column) {
            if (this.sort?.key !== column.key) return 'sort';
            return this.sort.direction === 'asc' ? 'sortUp' : 'sortDown';
        },
        ariaSort(column) {
            if (!column.sortable) return null;
            if (this.sort?.key !== column.key) return 'none';
            return this.sort.direction === 'asc' ? 'ascending' : 'descending';
        },
        toggleRow(key) {
            this.selected = this.selected.includes(key) ? this.selected.filter((k) => k !== key) : [...this.selected, key];
            this.$emit('update:selection', this.selected);
        },
        toggleAll() {
            this.selected = this.allSelected ? [] : this.rows.map((r) => r[this.rowKey]);
            this.$emit('update:selection', this.selected);
        },
        clearSelection() {
            this.selected = [];
            this.$emit('update:selection', []);
        },
    },
};
</script>
