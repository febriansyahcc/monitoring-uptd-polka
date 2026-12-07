<template>
  <ChartCard
    title="Produksi harian per engine"
    description="Batang = produksi tiap engine (selisih stand akhir), garis = total harian"
    :empty="dates.length === 0"
  >
    <!-- Status tiap engine: menjelaskan kenapa batang suatu engine belum muncul -->
    <template #controls>
      <ul class="flex flex-wrap gap-2" aria-label="Status produksi per engine">
        <li
          v-for="item in engineStatus"
          :key="item.key"
          :class="[
            'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border text-caption',
            item.tone === 'ok' ? 'border-line text-fg' : item.tone === 'warn' ? 'border-warn/40 bg-warn-soft text-warn' : 'border-line text-fg-muted',
          ]"
        >
          <span class="font-medium">{{ item.label }}</span>
          <span>· {{ item.text }}</span>
        </li>
      </ul>
    </template>

    <ApexChart type="line" :options="chartOptions" :series="chartSeries" />

    <template #empty>
      <div class="rounded-lg border border-dashed border-line p-4 text-body">
        <p class="font-medium text-fg">{{ logs.length ? 'Produksi belum bisa dihitung' : 'Belum ada data kWh Engine untuk bulan ini' }}</p>
        <p class="mt-1 text-fg-muted">
          Produksi tiap engine = stand “Akhir” dikurangi stand “Akhir” pencatatan sebelumnya. Isi kolom
          <span class="font-medium text-fg">Stand Akhir kWh Produksi → Akhir</span> di tabel kWh per engine; pengisian pertama
          menjadi titik awal dan produksi muncul mulai pencatatan berikutnya.
        </p>
      </div>
    </template>
  </ChartCard>
</template>

<script setup>
import { ref, computed, inject } from 'vue';
import ChartCard from '@/Components/Shared/ChartCard.vue';
import ApexChart from '@/Components/Shared/ApexChart.vue';
import { baseChartOptions, chartTokens, seriesColors } from '@/utils/chartTheme';

const props = defineProps({
  logs: {
    type: Array,
    required: true,
  },
  engines: {
    type: Array,
    required: true,
  },
  isDarkMode: {
    type: Boolean,
    default: false,
  },
});

const isDarkModeRef = inject('isDarkMode', ref(props.isDarkMode));

const dayMonth = (date) => `${date.slice(8, 10)}/${date.slice(5, 7)}`;

// Produksi harian dijumlahkan per tanggal per engine. Hanya tanggal yang produksinya terhitung,
// supaya catatan stand awal / kolom Akhir kosong tidak tampil sebagai grafik 0 yang kosong.
const dates = computed(() =>
  [...new Set(props.logs.filter(item => item.produksi !== null).map(item => item.recorded_date))].sort()
);

// Status per engine dalam bulan ini
const engineStatus = computed(() =>
  props.engines.map((engine) => {
    const rows = props.logs.filter(item => item.engine === engine.key);
    const counted = rows.filter(item => item.produksi !== null).length;
    const baseline = rows.find(item => item.stand_akhir !== null && item.produksi === null);
    let text;
    let tone;
    if (counted > 0) {
      text = `${counted} hari terhitung`;
      tone = 'ok';
    } else if (baseline) {
      text = `stand awal ${dayMonth(baseline.recorded_date)}, menunggu pencatatan berikutnya`;
      tone = 'warn';
    } else if (rows.length) {
      text = 'kolom Akhir belum diisi';
      tone = 'warn';
    } else {
      text = 'belum ada data';
      tone = 'muted';
    }
    return { key: engine.key, label: engine.label, text, tone };
  })
);

const categories = computed(() => {
  return dates.value.map(date => {
    const parts = date.split('-');
    return `${parts[2]}/${parts[1]}`;
  });
});

const productionOf = (date, engineKey = null) => {
  const rows = props.logs.filter(item =>
    item.recorded_date === date && item.produksi !== null && (engineKey === null || item.engine === engineKey)
  );
  return rows.length ? rows.reduce((sum, item) => sum + item.produksi, 0) : null;
};

const chartSeries = computed(() => {
  const engineSeries = props.engines.map(engine => ({
    name: engine.label,
    type: 'column',
    data: dates.value.map(date => productionOf(date, engine.key)),
  }));

  return [
    ...engineSeries,
    {
      name: 'Total produksi',
      type: 'line',
      data: dates.value.map(date => productionOf(date)),
    },
  ];
});

const formatKwh = (val) => (val !== null && val !== undefined ? `${Number(val).toLocaleString('id-ID', { maximumFractionDigits: 0 })} kWh` : '-');

const chartOptions = computed(() => {
  const isDark = isDarkModeRef.value;
  const base = baseChartOptions(isDark);
  const engineCount = props.engines.length;

  return {
    ...base,
    chart: { ...base.chart, type: 'line', stacked: false },
    // Engine = palet kategorikal grafik; garis total = warna teks utama agar menonjol tanpa warna baru
    colors: [...seriesColors(isDark, engineCount), chartTokens(isDark).text],
    stroke: { width: [...props.engines.map(() => 0), 2], curve: 'smooth' },
    plotOptions: { bar: { columnWidth: '55%', borderRadius: 2 } },
    fill: { opacity: [...props.engines.map(() => 0.9), 1] },
    markers: { size: [...props.engines.map(() => 0), 3], hover: { size: 5 } },
    xaxis: { ...base.xaxis, categories: categories.value },
    yaxis: { labels: { ...base.yaxis.labels, formatter: formatKwh } },
    tooltip: { ...base.tooltip, shared: true, intersect: false, y: { formatter: formatKwh } },
    legend: { ...base.legend, position: 'top', horizontalAlign: 'left' },
  };
});
</script>
