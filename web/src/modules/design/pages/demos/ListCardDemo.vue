<script setup lang="ts">
import { exportList, ListCard, ListRows, ListShare, useQuickFilter, type ListColumn } from '@/components/app/list-card'
import { useClientList } from '@/components/app/list-toolbar'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { computed, ref, watch } from 'vue'

// A scoped list card: own search, quick tabs synced with the filters, Export + Copy link, New, and the paging
// footer. A stand-in for useListQuery(): the rows are paged here; in the app the server pages them.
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
  { n: 'Echo', k: 'b', v: 23 },
  { n: 'Foxtrot', k: 'c', v: 61 },
  { n: 'Golf', k: 'a', v: 54 },
]
const q = ref('')
const client = useClientList<Sample>({
  noun: 'samples',
  rows: SAMPLES,
  query: q,
  search: (r, s) => r.n.toLowerCase().includes(s),
  sorts: [
    { value: 'n', label: 'Name', get: (r) => r.n },
    { value: 'v', label: 'Value', get: (r) => r.v },
  ],
  fields: [
    { key: 'k', label: 'Kind', type: 'select', options: [{ value: 'a', label: 'Kind A' }, { value: 'b', label: 'Kind B' }, { value: 'c', label: 'Kind C' }], get: (r) => r.k },
    { key: 'v', label: 'Value', type: 'number', get: (r) => r.v },
  ],
})
const page = ref(1)
const perPage = ref(5)
watch([q, client.filters, client.sort, client.order], () => (page.value = 1))
const all = client.rows
const meta = computed(() => {
  const total = all.value.length
  const last = Math.max(1, Math.ceil(total / perPage.value))
  return { total, per_page: perPage.value, current_page: page.value, last_page: last, from: total ? (page.value - 1) * perPage.value + 1 : 0, to: Math.min(page.value * perPage.value, total) }
})
const shown = computed(() => all.value.slice((page.value - 1) * perPage.value, page.value * perPage.value))
const list = {
  ...client,
  meta,
  page,
  perPage,
  goToPage: (n: number) => (page.value = n),
  setPerPage: (n: number) => {
    perPage.value = n
    page.value = 1
  },
}

const quick = useQuickFilter(client, 'k')
const count = (k?: string) => SAMPLES.filter((r) => !k || r.k === k).length
const tabs = [{ value: 'all', label: 'All', count: count() }, { value: 'a', label: 'Kind A', count: count('a') }, { value: 'b', label: 'Kind B', count: count('b') }, { value: 'c', label: 'Kind C', count: count('c') }]
const cols: ListColumn<Sample>[] = [
  { key: 'n', label: 'Name', identity: true, priority: 1, min: 180, sort: 'n', text: (r) => r.n },
  { key: 'k', label: 'Kind', priority: 3, min: 90, fold: 'badge', text: (r) => `Kind ${r.k.toUpperCase()}` },
  { key: 'note', label: 'Note', priority: 4, min: 160, fold: 'meta', text: (r) => (r.v > 50 ? 'Above target' : 'Within range') },
  { key: 'state', label: 'State', status: true, priority: 2, min: 100, text: (r) => (r.v > 50 ? 'High' : 'Normal'), variant: (r) => (r.v > 50 ? 'warning' : 'secondary') },
  { key: 'v', label: 'Value', hero: true, priority: 1, min: 90, sort: 'v', sub: 'units', text: (r) => String(r.v) },
]
const exportSamples = () => exportList(shown.value, [['Name', (r) => r.n], ['Kind', (r) => r.k], ['Value', (r) => r.v]], 'samples', 'Demo')
</script>

<template>
  <ListCard v-model:quick="quick" v-model:search="q" :list="list" :tabs="tabs" :refresh="false" :per-page-options="[5, 10, 25]" placeholder="Search samples">
    <template #actions><ListShare :export-fn="exportSamples" /><Button size="sm"><Icon name="Plus" :size="15" /><span class="hidden sm:inline">New</span></Button></template>
    <ListRows :list="list" :rows="shown" :columns="cols" :row-key="(r) => r.n" empty="No samples match." />
  </ListCard>
</template>
