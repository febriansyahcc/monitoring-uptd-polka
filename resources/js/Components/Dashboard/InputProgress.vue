<template>
  <Card :title="`Kelengkapan input · ${progress.shift.label}`" :description="isToday ? 'Yang perlu diisi hari ini' : `Kelengkapan pada ${formatDate(progress.date)}`" flush>
    <ul class="divide-y divide-line border-t border-line">
      <li v-for="item in visibleItems" :key="item.module" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 sm:px-5 py-3">
        <div class="w-32 shrink-0">
          <p class="text-body font-medium text-fg">{{ item.label }}</p>
          <p class="text-caption text-fg-muted">{{ item.scope }}</p>
        </div>

        <div class="flex-1 min-w-[10rem]">
          <template v-if="item.total">
            <div
              class="h-1.5 rounded-full bg-surface-muted overflow-hidden"
              role="progressbar"
              :aria-valuenow="percent(item)"
              aria-valuemin="0"
              aria-valuemax="100"
              :aria-label="`${item.label}: ${statusText(item)}`"
            >
              <div :class="['h-full rounded-full', isComplete(item) ? 'bg-ok' : 'bg-brand']" :style="{ width: percent(item) + '%' }"></div>
            </div>
            <p class="mt-1 text-caption tabular-nums text-fg-muted">
              <span v-if="isComplete(item)" class="text-ok font-medium">Lengkap</span>
              <!-- kWh: dipecah per jenis (Engine x/4 · Penyulang y/7) supaya jelas yang kurang -->
              <template v-else-if="item.breakdown">
                <template v-for="(part, index) in item.breakdown" :key="part.label">
                  <template v-if="index > 0"> · </template>
                  <span :class="part.filled >= part.total ? 'text-ok' : ''">{{ part.label }} {{ part.filled }}/{{ part.total }}</span>
                </template>
              </template>
              <template v-else>{{ statusText(item) }}</template>
              <template v-if="item.module === 'bbm' && item.filled === 0 && item.last_date"> · terakhir {{ item.last_date }}</template>
            </p>
            <p v-if="item.warning" class="mt-0.5 text-caption text-warn">{{ item.warning }}</p>
          </template>
          <p v-else class="text-caption tabular-nums text-fg-muted">
            {{ item.filled > 0 ? `${item.filled} ${item.unit}` : 'Belum ada catatan' }}
          </p>
        </div>

        <Link
          v-if="can(item.input_permission) && !isComplete(item)"
          :href="item.href"
          class="ml-auto inline-flex items-center gap-1 min-h-9 text-label font-medium text-brand-text hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand rounded"
        >
          {{ hasAny(item) ? 'Lanjutkan' : 'Isi' }}
          <ArrowRight class="w-4 h-4" aria-hidden="true" />
        </Link>
      </li>
    </ul>
  </Card>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from 'lucide-vue-next';
import Card from '@/Components/Shared/Card.vue';
import { usePermission } from '@/composables/usePermission';
import { formatDate } from '@/utils/format';

const props = defineProps({
  // { shift: {key,label}, date, items: [{ module, label, scope, filled, total|null, unit, href, view_permission, input_permission,
  //   last_date?, partial?, cells_filled?, cells_total? }] }
  // Arus: filled = interval lengkap (semua penyulang), partial = interval terisi sebagian, cells_* = sel penyulang × interval
  progress: { type: Object, required: true },
  isToday: { type: Boolean, default: true },
});

const { can } = usePermission();

// Modul yang tidak boleh dilihat user tidak ditampilkan
const visibleItems = computed(() => props.progress.items.filter((item) => can(item.view_permission)));

const isComplete = (item) => item.total !== null && item.filled >= item.total;
const hasAny = (item) => item.filled > 0 || (item.partial ?? 0) > 0;

// Panjang bar: arus memakai sel terisi (penyulang × interval) supaya isian sebagian tetap terlihat
const percent = (item) => {
  const ratio = item.cells_total ? item.cells_filled / item.cells_total : item.filled / item.total;
  return Math.min(100, Math.round(ratio * 100));
};

const statusText = (item) => {
  if (isComplete(item)) return 'Lengkap';
  if (!hasAny(item)) return 'Belum diisi';
  if (item.partial === undefined) return `${item.filled}/${item.total} ${item.unit}`;
  const base = `${item.filled}/${item.total} ${item.unit} lengkap`;
  return item.partial > 0 ? `${base} · ${item.partial} terisi sebagian` : base;
};
</script>
