<template>
  <Head title="Operasi Engine" />
  <div class="space-y-4">
    <!-- Filter tanggal + jenis engine + jenis logsheet (judul halaman ada di Header) -->
    <div class="flex flex-wrap items-center gap-2">
      <label class="sr-only" for="engine-date">Tanggal</label>
      <input
        id="engine-date"
        type="date"
        v-model="dateFilter"
        @change="applyFilter"
        class="h-9 px-3 rounded-lg border border-line bg-surface text-body tabular-nums text-fg focus:outline-none focus:border-brand focus:ring-2 focus:ring-brand/20"
      />
      <Segmented :modelValue="engineType" @update:modelValue="changeEngineType" :options="engineTypes" label="Jenis engine" />
      <Segmented v-model="activeTab" :options="tabs" label="Jenis logsheet" tabs class="sm:ml-auto" />
      <ExportMenu
        class="ml-auto sm:ml-0"
        url="/monitoring-operasi-engine"
        granularity="day"
        :params="{ date: selectedDate }"
        :max-span="31"
        :sections="exportSections"
      />
    </div>

    <TrendChart
      :key="`${engineType}-${activeTab}`"
      :title="trend.title"
      description="Pembacaan per jam pada tanggal terpilih; pilih parameter untuk melihat garisnya"
      :rows="trend.rows"
      x-key="recorded_time"
      :x-label="hourLabel"
      :groups="trend.groups"
      empty-text="Belum ada data pada tanggal ini."
    />

    <template v-if="engineType === 'cat'">
      <GroupedLogTable
        v-if="activeTab === 'control_panel'"
        :logs="controlPanelLogs"
        :engines="engines"
        :groups="controlPanelGroups"
        :selectedDate="selectedDate"
        description="Pembacaan panel kontrol generator per jam per engine"
      />

      <EngineAreaTable
        v-else
        :logs="engineAreaLogs"
        :engines="engines"
        :fixedFields="engineAreaFixedFields"
        :choiceGroups="engineAreaChoiceGroups"
        :selectedDate="selectedDate"
      />
    </template>

    <template v-else>
      <GroupedLogTable
        v-if="activeTab === 'control_panel'"
        :logs="abcControlPanelLogs"
        :groups="abcControlPanelGroups"
        :selectedDate="selectedDate"
        title="Control Panel ABC #6"
        endpoint="/monitoring-operasi-engine/abc/control-panel"
        engineType="abc"
      />

      <GroupedLogTable
        v-else
        :logs="abcEngineAreaLogs"
        :groups="abcEngineAreaGroups"
        :selectedDate="selectedDate"
        title="Engine Area ABC #6"
        endpoint="/monitoring-operasi-engine/abc/engine-area"
        tab="engine_area"
        engineType="abc"
      />
    </template>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { queryParam } from '@/utils/url';
import GroupedLogTable from '@/Components/EngineOperation/GroupedLogTable.vue';
import EngineAreaTable from '@/Components/EngineOperation/EngineAreaTable.vue';
import Segmented from '@/Components/Shared/Segmented.vue';
import ExportMenu from '@/Components/Shared/ExportMenu.vue';
import TrendChart from '@/Components/Shared/TrendChart.vue';

const props = defineProps({
  selectedDate: String,
  engineType: { type: String, default: 'cat' },
  engineTypes: Array,
  // CAT #4
  engines: Array,
  controlPanelLogs: Array,
  engineAreaLogs: Array,
  controlPanelGroups: Array,
  engineAreaFixedFields: Array,
  engineAreaChoiceGroups: Array,
  // ABC #6
  abcControlPanelLogs: Array,
  abcEngineAreaLogs: Array,
  abcControlPanelGroups: Array,
  abcEngineAreaGroups: Array,
});

// Tab dibaca dari ?tab= agar tetap sama setelah pindah tanggal (mis. setelah simpan data tanggal lain)
const activeTab = ref(queryParam(usePage().url, 'tab', ['control_panel', 'engine_area'], 'control_panel'));

const tabs = [
  { key: 'control_panel', label: 'Control panel' },
  { key: 'engine_area', label: 'Engine area' },
];

// Bagian unduhan = jenis engine × logsheet; yang sedang tampil didahulukan
const exportSections = computed(() => {
  const all = ['cat', 'abc'].flatMap((engine) =>
    tabs.map((tab) => ({
      key: `${engine}_${tab.key}`,
      label: `${engine === 'cat' ? 'CAT #4' : 'ABC #6'} – ${tab.label}`,
    }))
  );
  const current = `${props.engineType}_${activeTab.value}`;
  return [...all.filter((s) => s.key === current), ...all.filter((s) => s.key !== current)];
});

// Grafik tren per jam (REVISI 2): satu set garis per grup kolom logsheet
const hourLabel = (time) => String(time).slice(0, 5);

const toSeries = (fields) => fields.map((field) => ({ key: field.key, label: field.label }));

const trend = computed(() => {
  const engineLabel = props.engineType === 'cat' ? 'CAT #4' : 'ABC #6';
  const tabLabel = activeTab.value === 'control_panel' ? 'Control Panel' : 'Engine Area';
  const title = `Tren ${tabLabel} ${engineLabel}`;

  if (props.engineType === 'abc') {
    const isPanel = activeTab.value === 'control_panel';
    const groups = (isPanel ? props.abcControlPanelGroups : props.abcEngineAreaGroups) ?? [];
    return {
      title,
      rows: (isPanel ? props.abcControlPanelLogs : props.abcEngineAreaLogs) ?? [],
      groups: groups.map((group) => ({ key: group.key, section: group.section, label: group.label, unit: group.unit, series: toSeries(group.fields) })),
    };
  }

  if (activeTab.value === 'control_panel') {
    return {
      title,
      rows: props.controlPanelLogs ?? [],
      groups: (props.controlPanelGroups ?? []).map((group, index) => ({
        key: `cp${index}`,
        label: group.label,
        unit: group.unit,
        series: toSeries(group.fields),
      })),
    };
  }

  return {
    title,
    rows: props.engineAreaLogs ?? [],
    groups: [
      ...(props.engineAreaFixedFields ?? []).map((field) => ({
        key: field.key,
        label: field.label,
        unit: field.unit,
        series: [{ key: field.key, label: field.label }],
      })),
      ...(props.engineAreaChoiceGroups ?? []).map((group) => ({
        key: group.key,
        label: group.label,
        unit: group.unit,
        series: toSeries(group.options),
      })),
    ],
  };
});

const dateFilter = ref(props.selectedDate);

const visit = (engineType) =>
  router.get(
    '/monitoring-operasi-engine',
    { date: dateFilter.value, tab: activeTab.value, engine: engineType },
    { preserveState: true, preserveScroll: true }
  );

const applyFilter = () => visit(props.engineType);

// Data tiap jenis engine dimuat dari server, jadi pindah jenis = muat ulang halaman
const changeEngineType = (engineType) => {
  if (engineType !== props.engineType) visit(engineType);
};
</script>
