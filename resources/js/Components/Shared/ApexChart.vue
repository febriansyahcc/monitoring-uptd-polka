<template>
  <apexchart :key="renderKey" :type="type" :height="height" :width="width" :options="options" :series="series" />
</template>

<script setup>
/**
 * Pengganti <apexchart> untuk grafik yang memakai fungsi formatter (sumbu, tooltip).
 *
 * vue3-apexcharts (1.11.x) menyalin opsi dengan JSON.parse(JSON.stringify(...)) setiap kali
 * opsi/data berubah, sehingga semua fungsi formatter terbuang: setelah data disimpan atau
 * pilihan diganti, angka tampil tanpa pemisah ribuan dan satuan. Komponen ini merender ulang
 * grafik (ganti key) setiap kali opsi atau data berubah, sehingga ApexCharts selalu dibuat
 * dari opsi asli lengkap dengan formatter-nya.
 *
 *   <ApexChart type="line" :options="chartOptions" :series="chartSeries" />
 */
import { ref, watch } from 'vue';

const props = defineProps({
  type: { type: String, default: 'line' },
  height: { type: [String, Number], default: '100%' },
  width: { type: [String, Number], default: '100%' },
  options: { type: Object, required: true },
  series: { type: Array, required: true },
});

const renderKey = ref(0);

// Opsi & data dari computed selalu objek baru saat berubah, jadi cukup dibandingkan referensinya
watch([() => props.options, () => props.series], () => {
  renderKey.value += 1;
});
</script>
