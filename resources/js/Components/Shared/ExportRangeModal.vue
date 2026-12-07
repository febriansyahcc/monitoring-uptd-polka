<template>
  <Modal :show="show" title="Unduh data – rentang khusus" max-width="md" @close="$emit('close')">
    <form :id="formId" class="space-y-4" novalidate @submit.prevent="submit">
      <div class="space-y-1">
        <span class="block text-label font-medium text-fg-muted" aria-hidden="true">Format file</span>
        <Segmented v-model="format" :options="formatOptions" label="Format file" />
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <FormField
          v-model="start"
          :label="granularity === 'month' ? 'Bulan mulai' : 'Tanggal mulai'"
          :type="inputType"
          :max="maxValue"
          :error="error?.field === 'start' ? error.message : null"
          required
        />
        <FormField
          v-model="end"
          :label="granularity === 'month' ? 'Bulan akhir' : 'Tanggal akhir'"
          :type="inputType"
          :min="start || null"
          :max="maxValue"
          :error="error?.field === 'end' ? error.message : null"
          required
        />
      </div>

      <FormField
        v-if="format === 'csv' && sections.length > 1"
        label="Bagian data"
        hint="File CSV hanya memuat satu bagian. Pilih Excel untuk semua bagian sekaligus."
        v-slot="{ id, inputClass, describedBy }"
      >
        <select :id="id" v-model="section" :class="inputClass" :aria-describedby="describedBy">
          <option v-for="s in sections" :key="s.key" :value="s.key">{{ s.label }}</option>
        </select>
      </FormField>

      <p class="text-caption text-fg-muted">
        Rentang maksimal {{ maxSpan }} {{ granularity === 'month' ? 'bulan' : 'hari' }}, termasuk {{ granularity === 'month' ? 'bulan' : 'tanggal' }} mulai dan akhir.
        <template v-if="note">{{ note }}</template>
        <template v-if="!error && start && end">
          Terpilih: <span class="tabular-nums text-fg">{{ span }} {{ granularity === 'month' ? 'bulan' : 'hari' }}</span>.
        </template>
      </p>
    </form>

    <template #footer>
      <Button variant="secondary" class="flex-1" @click="$emit('close')">Batal</Button>
      <Button type="submit" :form="formId" class="flex-1" :disabled="!!error">
        <Download class="w-4 h-4" aria-hidden="true" />
        <span>Unduh</span>
      </Button>
    </template>
  </Modal>
</template>

<script setup>
/**
 * Dialog rentang khusus untuk ExportMenu. Validasi di sini meniru ExportRequest di server
 * (server tetap memvalidasi ulang). "Hari ini" diambil dari jam server (WIT).
 */
import { computed, ref, useId, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';
import Modal from '@/Components/Shared/Modal.vue';
import FormField from '@/Components/Shared/FormField.vue';
import Segmented from '@/Components/Shared/Segmented.vue';
import Button from '@/Components/Shared/Button.vue';
import { buildExportUrl, rangeError, serverToday, spanUnits, triggerDownload } from '@/utils/export';

const props = defineProps({
  show: { type: Boolean, default: false },
  url: { type: String, required: true },
  granularity: { type: String, default: 'month' },
  maxSpan: { type: Number, default: 12 },
  sections: { type: Array, default: () => [] },
  initial: { type: String, default: null }, // nilai filter halaman (YYYY-MM / YYYY-MM-DD)
  extraParams: { type: Object, default: () => ({}) },
  note: { type: String, default: null }, // keterangan tambahan, mis. "memuat semua shift"
});

const emit = defineEmits(['close']);

const page = usePage();
const formId = `export-range-${useId()}`;
const formatOptions = [
  { key: 'xlsx', label: 'Excel (.xlsx)' },
  { key: 'csv', label: 'CSV (.csv)' },
];

const format = ref('xlsx');
const start = ref('');
const end = ref('');
const section = ref(props.sections[0]?.key ?? null);

const inputType = computed(() => (props.granularity === 'month' ? 'month' : 'date'));
const today = computed(() => serverToday(page.props.serverNowMs));
const maxValue = computed(() => (props.granularity === 'month' ? today.value.slice(0, 7) : today.value));

const error = computed(() =>
  rangeError({ granularity: props.granularity, start: start.value, end: end.value, maxSpan: props.maxSpan, today: today.value })
);
const span = computed(() => spanUnits(props.granularity, start.value, end.value));

// Setiap dibuka: isi awal = periode yang sedang tampil (dibatasi hari/bulan ini).
watch(
  () => props.show,
  (visible) => {
    if (!visible) return;
    const value = props.initial && props.initial <= maxValue.value ? props.initial : maxValue.value;
    start.value = value;
    end.value = value;
    section.value = props.sections[0]?.key ?? null;
  }
);

const submit = () => {
  if (error.value) return;
  const href = buildExportUrl(props.url, {
    ...props.extraParams,
    format: format.value,
    mode: 'range',
    start: start.value,
    end: end.value,
    section: format.value === 'csv' && props.sections.length > 1 ? section.value : null,
  });
  triggerDownload(href);
  emit('close');
};
</script>
