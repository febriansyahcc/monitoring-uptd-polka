<template>
  <ChartCard :title="title" :description="description" :empty="categories.length === 0" :empty-text="emptyText">
    <template v-if="filter || groups.length > 1" #controls>
      <label v-if="filter" class="flex items-center gap-2 text-label text-fg-muted">
        <span>{{ filter.label }}</span>
        <select v-model="filterValue" :class="selectClass">
          <option v-for="option in filter.options" :key="option.key" :value="option.key">{{ option.label }}</option>
        </select>
      </label>
      <label v-if="groups.length > 1" class="flex items-center gap-2 text-label text-fg-muted min-w-0">
        <span>Parameter</span>
        <select v-model="groupKey" :class="[selectClass, 'max-w-[16rem]']">
          <option v-for="group in groups" :key="group.key" :value="group.key">{{ groupLabel(group) }}</option>
        </select>
      </label>
    </template>

    <apexchart :key="renderKey" type="line" height="100%" width="100%" :options="chartOptions" :series="chartSeries" />
  </ChartCard>
</template>

<script setup>
/**
 * Grafik garis tren (REVISI 2): satu garis per kolom data, sumbu X = tanggal atau jam.
 *
 *   <TrendChart
 *     title="Tren kWh engine"
 *     :rows="engineLogs" x-key="recorded_date" :x-label="dayMonth"
 *     :filter="{ label: 'Engine', key: 'engine', options: engines }"
 *     :groups="[{ key: 'stand', label: 'Stand akhir', unit: 'kWh', series: [{ key: 'stand_akhir', label: 'kWh Akhir' }, { key: 'stand_edmi_mk10', label: 'EDMI MK10' }] }]"
 *   />
 *
 * - `groups`: set garis yang bisa dipilih (dropdown "Parameter" muncul bila lebih dari satu).
 * - `filter`: saring baris menurut satu kolom (mis. engine / penyulang).
 * - Garis dalam satu grup berbagi sumbu Y, jadi kelompokkan besaran yang skalanya sebanding.
 */
import { ref, computed, inject, watch } from 'vue';
import ChartCard from '@/Components/Shared/ChartCard.vue';
import { baseChartOptions, seriesColors } from '@/utils/chartTheme';

const props = defineProps({
  title: { type: String, required: true },
  description: { type: String, default: null },
  rows: { type: Array, required: true },
  xKey: { type: String, required: true },
  xLabel: { type: Function, default: (value) => String(value) },
  // [{ key, label, unit?, section?, series: [{ key, label }] }]
  groups: { type: Array, required: true },
  // { label, key, options: [{ key, label }] }
  filter: { type: Object, default: null },
  emptyText: { type: String, default: 'Belum ada data untuk ditampilkan.' },
});

const isDarkMode = inject('isDarkMode', ref(false));

const selectClass =
  'h-8 px-2 rounded-lg border border-line bg-surface text-body text-fg focus:outline-none focus:border-brand focus:ring-2 focus:ring-brand/20';

const groupLabel = (group) => (group.section ? `${group.section} – ${group.label}` : group.label);

const groupKey = ref(props.groups[0]?.key ?? null);
const filterValue = ref(props.filter?.options?.[0]?.key ?? null);

// Pilihan bisa berubah setelah data dimuat ulang (mis. pindah jenis engine)
watch(() => props.groups, (groups) => {
  if (!groups.some((group) => group.key === groupKey.value)) groupKey.value = groups[0]?.key ?? null;
});
watch(() => props.filter, (filter) => {
  if (filter && !filter.options.some((option) => option.key === filterValue.value)) filterValue.value = filter.options[0]?.key ?? null;
});

const activeGroup = computed(() => props.groups.find((group) => group.key === groupKey.value) ?? props.groups[0]);

const filteredRows = computed(() =>
  props.filter ? props.rows.filter((row) => row[props.filter.key] === filterValue.value) : props.rows
);

// Hanya titik X yang punya minimal satu nilai pada set garis yang tampil
const xValues = computed(() => {
  const keys = activeGroup.value?.series.map((series) => series.key) ?? [];
  const values = filteredRows.value
    .filter((row) => keys.some((key) => row[key] !== null && row[key] !== undefined))
    .map((row) => row[props.xKey]);
  return [...new Set(values)].sort();
});

const categories = computed(() => xValues.value.map((value) => props.xLabel(value)));

const valueAt = (x, key) => {
  const row = filteredRows.value.find((item) => item[props.xKey] === x);
  const value = row?.[key];
  return value === null || value === undefined ? null : Number(value);
};

const chartSeries = computed(() =>
  (activeGroup.value?.series ?? []).map((series) => ({
    name: series.label,
    data: xValues.value.map((x) => valueAt(x, series.key)),
  }))
);

const formatter = (unit) => (value) => {
  if (value === null || value === undefined || Number.isNaN(value)) return '-';
  const text = Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
  return unit ? `${text} ${unit}` : text;
};

const chartOptions = computed(() => {
  const isDark = isDarkMode.value;
  const base = baseChartOptions(isDark);
  const series = activeGroup.value?.series ?? [];
  const format = formatter(activeGroup.value?.unit ?? '');

  return {
    ...base,
    chart: { ...base.chart, type: 'line', zoom: { enabled: false } },
    colors: seriesColors(isDark, series.length),
    stroke: { width: 2, curve: 'straight' },
    markers: { size: 3, hover: { size: 5 } },
    xaxis: { ...base.xaxis, categories: categories.value },
    yaxis: { labels: { ...base.yaxis.labels, formatter: format } },
    tooltip: { ...base.tooltip, shared: true, intersect: false, y: { formatter: format } },
    legend: { ...base.legend, show: true, showForSingleSeries: true, position: 'top', horizontalAlign: 'left' },
  };
});

// Pembaruan opsi ApexCharts membuang formatter sumbu/tooltip (angka tampil tanpa pemisah & satuan),
// jadi grafik dirender ulang setiap kali opsi atau datanya berubah.
const renderKey = ref(0);
watch([chartOptions, chartSeries], () => {
  renderKey.value += 1;
});
</script>
