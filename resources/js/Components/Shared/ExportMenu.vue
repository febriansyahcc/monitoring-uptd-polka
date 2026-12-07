<template>
  <div ref="root" class="relative" @keydown="onKeydown">
    <Button
      ref="trigger"
      variant="secondary"
      aria-haspopup="menu"
      :aria-expanded="open"
      :aria-controls="menuId"
      @click="toggle"
    >
      <Download class="w-4 h-4" aria-hidden="true" />
      <span>Unduh</span>
      <ChevronDown class="w-4 h-4 -mr-1 text-fg-muted" aria-hidden="true" />
    </Button>

    <div
      v-if="open"
      :id="menuId"
      ref="menu"
      role="menu"
      :aria-label="`Unduh data ${currentLabel}`"
      class="absolute right-0 z-40 mt-1 w-64 max-w-[calc(100vw-2rem)] rounded-lg border border-line bg-surface shadow-lg py-1 text-body"
    >
      <p class="px-3 pt-1.5 pb-1 text-caption text-fg-muted">
        Periode di layar: <span class="tabular-nums text-fg">{{ currentLabel }}</span>
      </p>

      <a
        v-for="item in quickItems"
        :key="item.key"
        role="menuitem"
        tabindex="-1"
        :href="item.href"
        download
        class="flex items-center gap-2.5 px-3 py-2 text-fg hover:bg-surface-muted focus:bg-surface-muted focus:outline-none"
        @click="close(false)"
      >
        <component :is="item.icon" class="w-4 h-4 text-fg-muted shrink-0" aria-hidden="true" />
        <span>{{ item.label }}</span>
      </a>

      <div class="my-1 border-t border-line" role="separator" />

      <button
        type="button"
        role="menuitem"
        tabindex="-1"
        class="w-full flex items-center gap-2.5 px-3 py-2 text-left text-fg hover:bg-surface-muted focus:bg-surface-muted focus:outline-none"
        @click="openRange"
      >
        <CalendarRange class="w-4 h-4 text-fg-muted shrink-0" aria-hidden="true" />
        <span>Rentang khusus…</span>
      </button>
    </div>

    <ExportRangeModal
      :show="showRange"
      :url="url"
      :granularity="granularity"
      :max-span="maxSpan"
      :sections="sections"
      :initial="currentValue"
      :extra-params="rangeParams"
      :note="rangeNote"
      @close="showRange = false"
    />
  </div>
</template>

<script setup>
/**
 * Tombol "Unduh" + menu: Excel/CSV untuk periode yang sedang tampil, atau rentang khusus.
 * Unduhan memakai link biasa (bukan request Inertia) agar browser langsung menyimpan file.
 *
 *   <ExportMenu url="/monitoring-bbm" granularity="month" :params="{ month: selectedMonth }" :max-span="12" />
 *
 * - params      : filter halaman saat ini (date/month/shift…), diteruskan apa adanya.
 * - granularity : 'day' (param `date`) | 'month' (param `month`).
 * - sections    : [{ key, label }] bila export punya beberapa bagian; CSV = satu file per bagian.
 * - rangeParams : param tambahan untuk mode rentang (mis. tanpa shift).
 * - rangeNote   : keterangan di dialog rentang (mis. "Rentang memuat semua shift.").
 * Link memakai atribut `download` agar tidak memicu penjaga `beforeunload` halaman.
 */
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { CalendarRange, ChevronDown, Download, FileSpreadsheet, FileText } from 'lucide-vue-next';
import Button from '@/Components/Shared/Button.vue';
import ExportRangeModal from '@/Components/Shared/ExportRangeModal.vue';
import { buildExportUrl, periodLabel } from '@/utils/export';

const props = defineProps({
  url: { type: String, required: true },
  granularity: { type: String, default: 'month' }, // day | month
  params: { type: Object, default: () => ({}) },
  maxSpan: { type: Number, default: 12 },
  sections: { type: Array, default: () => [] },
  rangeParams: { type: Object, default: () => ({}) },
  rangeNote: { type: String, default: null },
});

const root = ref(null);
const trigger = ref(null);
const menu = ref(null);
const open = ref(false);
const showRange = ref(false);
const menuId = `export-menu-${useId()}`;

const filterKey = computed(() => (props.granularity === 'day' ? 'date' : 'month'));
const currentValue = computed(() => props.params[filterKey.value] ?? null);
const currentLabel = computed(() => {
  const label = periodLabel(props.granularity, currentValue.value);
  return props.params.shift ? `${label}, shift ${props.params.shift}` : label;
});

const quickItems = computed(() => {
  const href = (format, section) => buildExportUrl(props.url, { ...props.params, format, section });
  const items = [{ key: 'xlsx', label: 'Excel (.xlsx)', icon: FileSpreadsheet, href: href('xlsx') }];

  if (props.sections.length > 1) {
    props.sections.forEach((s) =>
      items.push({ key: `csv-${s.key}`, label: `CSV – ${s.label}`, icon: FileText, href: href('csv', s.key) })
    );
  } else {
    items.push({ key: 'csv', label: 'CSV (.csv)', icon: FileText, href: href('csv') });
  }
  return items;
});

const menuItems = () => (menu.value ? [...menu.value.querySelectorAll('[role="menuitem"]')] : []);

const focusTrigger = () => trigger.value?.$el?.focus();

const onOutsideClick = (event) => {
  if (root.value && !root.value.contains(event.target)) close(false);
};

const toggle = () => (open.value ? close() : show());

const show = async () => {
  open.value = true;
  await nextTick();
  menuItems()[0]?.focus();
};

const close = (returnFocus = true) => {
  if (!open.value) return;
  open.value = false;
  if (returnFocus) focusTrigger();
};

const openRange = () => {
  close(false);
  showRange.value = true;
};

const onKeydown = (event) => {
  if (!open.value) return;
  const items = menuItems();
  const index = items.indexOf(document.activeElement);

  if (event.key === 'Escape') {
    event.preventDefault();
    close();
  } else if (event.key === 'ArrowDown') {
    event.preventDefault();
    items[(index + 1) % items.length]?.focus();
  } else if (event.key === 'ArrowUp') {
    event.preventDefault();
    items[(index - 1 + items.length) % items.length]?.focus();
  } else if (event.key === 'Home') {
    event.preventDefault();
    items[0]?.focus();
  } else if (event.key === 'End') {
    event.preventDefault();
    items[items.length - 1]?.focus();
  } else if (event.key === 'Tab') {
    close(false);
  }
};

watch(open, (visible) => {
  if (visible) document.addEventListener('mousedown', onOutsideClick);
  else document.removeEventListener('mousedown', onOutsideClick);
});

onBeforeUnmount(() => document.removeEventListener('mousedown', onOutsideClick));
</script>
