<script setup lang="ts">
import { ListRows, type ListColumn } from '@/components/app/list-card'
import { useClientList } from '@/components/app/list-toolbar'
import { Icon } from '@/components/ui/icon'
import { ref } from 'vue'

// the same columns at every width. Pick a card width and watch the columns fold into the row by priority.
interface Sample {
  n: string
  k: string
  v: number
}
const SAMPLES: Sample[] = [
  { n: 'Alpha', k: 'a', v: 12 },
  { n: 'Bravo', k: 'b', v: 40 },
  { n: 'Charlie', k: 'a', v: 7 },
  { n: 'Delta', k: 'c', v: 88 },
]
const list = useClientList<Sample>({
  noun: 'samples',
  rows: SAMPLES,
  sorts: [
    { value: 'n', label: 'Name', get: (r) => r.n },
    { value: 'v', label: 'Value', get: (r) => r.v },
  ],
  fields: [],
})
const cols: ListColumn<Sample>[] = [
  { key: 'n', label: 'Name', identity: true, priority: 1, min: 180, sort: 'n', text: (r) => r.n },
  { key: 'k', label: 'Kind', priority: 3, min: 90, fold: 'badge', text: (r) => `Kind ${r.k.toUpperCase()}` },
  { key: 'note', label: 'Note', priority: 4, min: 160, fold: 'meta', text: (r) => (r.v > 50 ? 'Above target' : 'Within range') },
  { key: 'owner', label: 'Owner', priority: 5, min: 140, fold: 'meta', muted: true, text: (r) => (r.v > 30 ? 'Amina Juma' : 'Rehema Mrema') },
  { key: 'state', label: 'State', status: true, priority: 2, min: 100, text: (r) => (r.v > 50 ? 'High' : 'Normal'), variant: (r) => (r.v > 50 ? 'warning' : 'secondary') },
  { key: 'v', label: 'Value', hero: true, priority: 1, min: 90, sort: 'v', sub: 'units', text: (r) => String(r.v) },
]
const WIDTHS = [960, 640, 420, 320]
const width = ref(960)
</script>

<template>
  <div class="grid gap-3">
    <div class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
      Card width
      <div class="inline-flex rounded-md bg-muted p-0.5" role="radiogroup" aria-label="Card width">
        <button v-for="w in WIDTHS" :key="w" type="button" role="radio" :aria-checked="width === w" :class="['h-7 rounded px-2.5 font-medium tnum', width === w ? 'bg-background text-foreground shadow' : '']" @click="width = w">{{ w }}px</button>
      </div>
    </div>
    <div class="overflow-hidden rounded-xl border bg-card transition-[max-width]" :style="{ maxWidth: `${width}px` }">
      <ListRows :list="list" :rows="list.rows.value" :columns="cols" :row-key="(r) => r.n" :base-meta="(r) => `Sample ${r.k.toUpperCase()}`">
        <template #icon><span class="grid h-10 w-10 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="Box" :size="17" /></span></template>
      </ListRows>
    </div>
    <p class="text-xs text-muted-foreground">The card measures its own width: status folds above the value, Kind onto the title line, Note and Owner into the meta line, then "+N more". Reference: docs/platform/p40-priority-columns.html.</p>
  </div>
</template>
