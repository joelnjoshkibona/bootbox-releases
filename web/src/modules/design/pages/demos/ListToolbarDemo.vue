<script setup lang="ts">
import { ListToolbar, useClientList } from '@/components/app/list-toolbar'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'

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
]
const list = useClientList<Sample>({
  noun: 'samples',
  rows: SAMPLES,
  search: (r, q) => r.n.toLowerCase().includes(q),
  sorts: [
    { value: 'n', label: 'Name', get: (r) => r.n },
    { value: 'v', label: 'Value', get: (r) => r.v },
  ],
  fields: [
    { key: 'k', label: 'Kind', type: 'select', options: [{ value: 'a', label: 'Kind A' }, { value: 'b', label: 'Kind B' }, { value: 'c', label: 'Kind C' }], get: (r) => r.k },
    { key: 'v', label: 'Value', type: 'number', get: (r) => r.v },
  ],
})
</script>

<template>
  <div class="grid gap-3">
    <ListToolbar :list="list"><Button size="sm"><Icon name="Plus" :size="15" />New</Button></ListToolbar>
    <p class="text-xs text-muted-foreground">{{ list.rows.value.length }} of 6 sample rows match. Try Filters and Sort.</p>
  </div>
</template>
