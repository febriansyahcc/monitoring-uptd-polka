<template>
  <div class="relative min-w-0 bg-surface">
    <component
      :is="href ? Link : 'div'"
      :href="href || undefined"
      :class="[
        'block h-full p-4 sm:p-5 min-w-0',
        info ? 'pr-10 sm:pr-11' : '',
        href ? 'hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand transition-colors' : '',
      ]"
    >
      <p class="text-label font-medium text-fg-muted">{{ label }}</p>

      <p class="mt-1.5 flex items-baseline gap-1.5">
        <!-- Kosong ditampilkan sebagai "—", bukan 0 (IMPLEMENTATION.md P4) -->
        <span class="text-kpi font-semibold tabular-nums text-fg">{{ value ?? '—' }}</span>
        <span v-if="value !== null && unit" class="text-body text-fg-muted">{{ unit }}</span>
      </p>

      <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-caption text-fg-muted">
        <StatusBadge v-if="status" :status="status" :label="statusLabel" />
        <span v-if="hint">{{ hint }}</span>
      </div>
      <p v-if="subhint" class="mt-1 text-caption text-fg-muted">{{ subhint }}</p>
    </component>

    <!-- Info sumber angka: tombol di luar link supaya tidak bersarang di elemen interaktif -->
    <div v-if="info" class="absolute top-3 right-3 sm:top-4 sm:right-4">
      <button
        ref="infoButton"
        type="button"
        class="p-1 rounded-md text-fg-subtle hover:text-fg hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
        :aria-label="`Penjelasan ${label}`"
        :aria-expanded="infoOpen"
        @click="infoOpen = !infoOpen"
        @keydown.escape="infoOpen = false"
        @blur="infoOpen = false"
      >
        <Info class="w-4 h-4" aria-hidden="true" />
      </button>
      <div
        v-if="infoOpen"
        role="tooltip"
        class="absolute right-0 top-full mt-1 z-20 w-64 p-3 rounded-lg border border-line bg-surface shadow-lg text-caption text-fg"
      >
        {{ info }}
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Info } from 'lucide-vue-next';
import StatusBadge from '@/Components/Shared/StatusBadge.vue';

defineProps({
  label: { type: String, required: true },
  // null = belum ada data
  value: { type: String, default: null },
  unit: { type: String, default: null },
  hint: { type: String, default: null },
  // Baris keterangan kedua (mis. data terakhir saat tanggal terpilih kosong)
  subhint: { type: String, default: null },
  status: { type: String, default: null },
  statusLabel: { type: String, default: null },
  // Penjelasan dari mana angka berasal (ikon info)
  info: { type: String, default: null },
  // Kolom bisa diklik ke halaman modul (hanya bila user boleh melihatnya)
  href: { type: String, default: null },
});

const infoOpen = ref(false);
</script>
