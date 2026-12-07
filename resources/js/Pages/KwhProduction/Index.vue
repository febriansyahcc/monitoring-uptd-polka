<template>
  <Head title="kWh Produksi" />
  <div class="space-y-4">
    <!-- Filter bulan + jenis data (judul halaman ada di Header) -->
    <div class="flex flex-wrap items-center gap-2">
      <label class="sr-only" for="kwh-month">Bulan</label>
      <input
        id="kwh-month"
        type="month"
        v-model="monthFilter"
        @change="applyMonthFilter"
        class="h-9 px-3 rounded-lg border border-line bg-surface text-body tabular-nums text-fg focus:outline-none focus:border-brand focus:ring-2 focus:ring-brand/20"
      />
      <Segmented v-model="activeTab" :options="tabs" label="Jenis data" tabs class="sm:ml-auto" />
      <ExportMenu
        class="ml-auto sm:ml-0"
        url="/monitoring-kwh"
        granularity="month"
        :params="{ month: selectedMonth }"
        :max-span="12"
        :sections="exportSections"
      />
    </div>

    <!-- Ringkasan bulan: satu strip, tanpa ikon -->
    <section class="grid grid-cols-3 gap-px bg-line border border-line rounded-lg overflow-hidden" aria-label="Ringkasan bulan">
      <KpiStat
        label="Produksi engine"
        :value="hasProduction ? formatQty(summary.totalProduksi, 0) : null"
        unit="kWh"
        :hint="hasProduction ? 'Bulan ini' : 'Belum bisa dihitung bulan ini'"
        info="Jumlah produksi semua engine bulan ini. Produksi tiap engine = stand “Akhir” dikurangi stand “Akhir” pencatatan sebelumnya."
      />
      <KpiStat label="PS total" :value="formatQty(summary.totalPsTotal, 0)" unit="kWh" hint="Bulan ini" />
      <KpiStat :label="`Hari tercatat · ${activeTabLabel}`" :value="String(activeDays)" unit="hari" />
    </section>

    <template v-if="activeTab === 'engine'">
      <KwhBarLineChart :logs="engineLogs" :engines="engines" :isDarkMode="isDarkMode" />
      <TrendChart
        title="Tren stand kWh & flowmeter engine"
        description="Garis harian per engine; pilih parameter untuk melihat garisnya"
        :rows="engineLogs"
        x-key="recorded_date"
        :x-label="dayMonth"
        :filter="{ label: 'Engine', key: 'engine', options: engines }"
        :groups="engineTrendGroups"
        empty-text="Belum ada data kWh Engine untuk bulan ini."
      />
      <KwhEngineTable :logs="engineLogs" :engines="engines" :selectedMonth="selectedMonth" :initialInputDate="initialInputDate" />
    </template>

    <template v-else-if="activeTab === 'penyulang'">
      <TrendChart
        title="Tren stand akhir kWh penyulang"
        description="Garis harian PM 800 dan EDMI MK10 (EX/IM) per penyulang"
        :rows="feederLogs"
        x-key="recorded_date"
        :x-label="dayMonth"
        :filter="{ label: 'Penyulang', key: 'feeder', options: feeders }"
        :groups="feederTrendGroups"
        empty-text="Belum ada data kWh Penyulang untuk bulan ini."
      />
      <KwhFeederTable
        :logs="feederLogs"
        :feeders="feeders"
        :standChoices="standChoices"
        :selectedMonth="selectedMonth"
      />
    </template>

    <template v-else>
      <TrendChart
        title="Tren PS Total"
        description="Garis harian kWh PS, kWh Digital, dan PS Total"
        :rows="psLogs"
        x-key="recorded_date"
        :x-label="dayMonth"
        :groups="psTrendGroups"
        empty-text="Belum ada data PS Total untuk bulan ini."
      />
      <KwhPsTotalTable
        :logs="psLogs"
        :selectedMonth="selectedMonth"
      />
    </template>
  </div>
</template>

<script setup>
import { ref, computed, inject } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { queryParam } from '@/utils/url';
import KwhBarLineChart from '@/Components/KwhProduction/KwhBarLineChart.vue';
import KwhEngineTable from '@/Components/KwhProduction/KwhEngineTable.vue';
import KwhFeederTable from '@/Components/KwhProduction/KwhFeederTable.vue';
import KwhPsTotalTable from '@/Components/KwhProduction/KwhPsTotalTable.vue';
import TrendChart from '@/Components/Shared/TrendChart.vue';
import Segmented from '@/Components/Shared/Segmented.vue';
import ExportMenu from '@/Components/Shared/ExportMenu.vue';
import KpiStat from '@/Components/Dashboard/KpiStat.vue';
import { formatQty } from '@/utils/format';

const isDarkMode = inject('isDarkMode');

const props = defineProps({
  engineLogs: Array,
  feederLogs: Array,
  psLogs: Array,
  engines: Array,
  feeders: Array,
  standChoices: Array,
  selectedMonth: String,
  summary: Object,
});

const tabs = [
  { key: 'engine', label: 'Engine' },
  { key: 'penyulang', label: 'Penyulang' },
  { key: 'ps_total', label: 'PS Total' },
];
// Tab dibaca dari ?tab= agar tetap sama setelah pindah bulan (mis. setelah simpan data bulan lain)
const activeTab = ref(queryParam(usePage().url, 'tab', tabs.map((tab) => tab.key), 'engine'));

// ?input=YYYY-MM-DD (dari tombol Dashboard) = langsung buka form tambah data engine pada tanggal itu
const inputParam = new URL(usePage().url, 'http://localhost').searchParams.get('input');
const initialInputDate = /^\d{4}-\d{2}-\d{2}$/.test(inputParam ?? '') ? inputParam : null;

// Produksi bulan ini terhitung bila ada minimal satu catatan dengan produksi (bukan hanya stand awal)
const hasProduction = computed(() => props.engineLogs.some((log) => log.produksi !== null));

const activeTabLabel = computed(() => ({ engine: 'engine', penyulang: 'penyulang', ps_total: 'PS total' })[activeTab.value]);
const activeDays = computed(
  () => ({ engine: props.summary.engineDays, penyulang: props.summary.feederDays, ps_total: props.summary.psDays })[activeTab.value]
);

// Bagian unduhan = tab; tab aktif didahulukan (CSV per bagian / default dialog rentang)
const exportSections = computed(() => [
  ...tabs.filter((tab) => tab.key === activeTab.value),
  ...tabs.filter((tab) => tab.key !== activeTab.value),
]);

// Grafik tren (REVISI 2)
const dayMonth = (date) => `${date.slice(8, 10)}/${date.slice(5, 7)}`;

// Skala tiap grup berbeda jauh (stand kWh ± jutaan, kWh PS ± ratusan ribu, flowmeter), jadi dipisah
const engineTrendGroups = [
  {
    key: 'stand',
    label: 'Stand akhir kWh produksi',
    unit: 'kWh',
    series: [
      { key: 'stand_akhir', label: 'kWh Akhir' },
      { key: 'stand_edmi_mk10', label: 'EDMI MK10' },
    ],
  },
  { key: 'ps', label: 'Stand akhir kWh PS', unit: 'kWh', series: [{ key: 'stand_kwh_ps', label: 'Stand Akhir kWh PS' }] },
  {
    key: 'flow',
    label: 'Flowmeter',
    unit: '',
    series: [
      { key: 'flowmeter_in', label: 'Flow In' },
      { key: 'flowmeter_out', label: 'Flow Out' },
    ],
  },
];

const feederTrendGroups = computed(() => [
  { key: 'stand', label: 'Stand akhir', unit: 'kWh', series: props.standChoices.map((choice) => ({ key: choice.key, label: choice.label })) },
]);

const psTrendGroups = [
  {
    key: 'ps',
    label: 'PS Total',
    unit: 'kWh',
    series: [
      { key: 'kwh_ps', label: 'kWh PS' },
      { key: 'kwh_digital', label: 'kWh Digital' },
      { key: 'ps_total', label: 'PS Total' },
    ],
  },
];

const monthFilter = ref(props.selectedMonth);

const applyMonthFilter = () => {
  router.get(
    '/monitoring-kwh',
    { month: monthFilter.value, tab: activeTab.value },
    { preserveState: true, preserveScroll: true }
  );
};
</script>
