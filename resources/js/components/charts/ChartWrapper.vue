<template>
    <div class="card">
        <div class="card-body">
            <h3 class="h6 mb-3">{{ title }}</h3>
            <LoadingState v-if="loading || !ready" :rows="4" />
            <ErrorState v-else-if="failed" :message="$t('charts.failed')" :retry="false" />
            <div v-show="ready && !loading && !failed" ref="chart" role="img" :aria-label="summary || title" />
            <!-- The numbers as a table, for screen readers and for anyone who wants them. -->
            <details v-if="ready && series.length" class="mt-2 small">
                <summary>{{ $t('charts.showData') }}</summary>
                <table class="table table-sm mt-2 mb-0">
                    <thead><tr><th scope="col" /><th v-for="s in series" :key="s.name" scope="col">{{ s.name }}</th></tr></thead>
                    <tbody>
                        <tr v-for="(label, i) in categories" :key="label">
                            <th scope="row">{{ label }}</th>
                            <td v-for="s in series" :key="s.name">{{ s.data[i] }}</td>
                        </tr>
                    </tbody>
                </table>
            </details>
        </div>
    </div>
</template>

<script>
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';

/**
 * A chart from the brand palette. ApexCharts is downloaded only when a chart is
 * shown (decision 50). The data is also offered as a table.
 */
const PALETTE = ['#244B9B', '#4169D8', '#16A36A', '#F2A93B', '#DC4C4C', '#7A8BA8'];

export default {
    name: 'ChartWrapper',
    components: { ErrorState, LoadingState },
    props: {
        title: { type: String, required: true },
        type: { type: String, default: 'bar', validator: (v) => ['bar', 'line', 'area', 'donut'].includes(v) },
        /** [{ name, data: number[] }]; for a donut, one series whose data matches categories. */
        series: { type: Array, required: true },
        categories: { type: Array, default: () => [] },
        height: { type: Number, default: 280 },
        loading: { type: Boolean, default: false },
        summary: { type: String, default: null },
    },
    data() {
        return { chart: null, ready: false, failed: false };
    },
    watch: {
        series: { deep: true, handler() { this.render(); } },
        categories() { this.render(); },
    },
    async mounted() {
        await this.render();
    },
    beforeUnmount() {
        this.chart?.destroy();
    },
    methods: {
        options() {
            const donut = this.type === 'donut';
            return {
                chart: { type: this.type, height: this.height, fontFamily: 'inherit', toolbar: { show: false }, animations: { enabled: !window.matchMedia('(prefers-reduced-motion: reduce)').matches } },
                colors: PALETTE,
                series: donut ? (this.series[0]?.data ?? []) : this.series,
                labels: donut ? this.categories : undefined,
                xaxis: donut ? undefined : { categories: this.categories },
                dataLabels: { enabled: donut },
                legend: { position: 'bottom' },
                grid: { borderColor: '#E5EAF2' },
                stroke: { width: this.type === 'bar' ? 0 : 2, curve: 'smooth' },
            };
        },
        async render() {
            try {
                const { default: ApexCharts } = await import('apexcharts');
                this.ready = true;
                await this.$nextTick();
                if (this.chart) {
                    await this.chart.updateOptions(this.options(), true, false);
                } else {
                    this.chart = new ApexCharts(this.$refs.chart, this.options());
                    await this.chart.render();
                }
            } catch {
                this.failed = true;
                this.ready = true;
            }
        },
    },
};
</script>
