<script setup lang="ts">
import { CardGrid } from '@/components/app/card-grid'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DropdownMenu } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { ref } from 'vue'

const emit = defineEmits<{ toast: [title: string] }>()
const loading = ref(false)
const rows = [
  { id: 1, name: 'Owner', desc: '41 of 41 permissions', kind: 'Main' },
  { id: 2, name: 'Admin', desc: '38 of 41 permissions', kind: 'Main' },
  { id: 3, name: 'Editor', desc: '17 of 41 permissions', kind: 'Main' },
  { id: 4, name: 'Branch supervisor', desc: '12 of 41 permissions', kind: 'Custom' },
  { id: 5, name: 'Auditor', desc: '9 of 41 permissions', kind: 'Custom' },
  { id: 6, name: 'Viewer', desc: '6 of 41 permissions', kind: 'Main' },
]
</script>

<template>
  <div class="grid gap-3">
    <Button size="sm" variant="outline" class="justify-self-start" @click="loading = !loading">{{ loading ? 'Show cards' : 'Show loading' }}</Button>
    <CardGrid :rows="loading ? [] : rows" :loading="loading" :columns="3" @open="(r) => emit('toast', `Opened ${r.name}`)">
      <template #card="{ row }">
        <span class="grid h-16 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="Shield" :size="22" /></span>
        <span class="min-w-0 px-0.5"><span class="flex items-center gap-1.5 text-sm font-medium"><span class="truncate">{{ row.name }}</span><Badge :variant="row.kind === 'Main' ? 'secondary' : 'outline'">{{ row.kind }}</Badge></span><span class="block truncate text-xs text-muted-foreground">{{ row.desc }}</span></span>
      </template>
      <template #actions="{ row }">
        <DropdownMenu :items="[{ id: 'o', label: 'Open', icon: 'ArrowUpRight' }, { id: 'd', label: 'Duplicate', icon: 'Copy' }]" @select="(it) => emit('toast', `${it.label} ${row.name}`)">
          <template #trigger><Button variant="ghost" size="icon-sm" :aria-label="`Actions for ${row.name}`"><Icon name="EllipsisVertical" :size="15" /></Button></template>
        </DropdownMenu>
      </template>
    </CardGrid>
    <p class="text-xs text-muted-foreground">flush + actionsClass: a full-bleed accent bar (Forms list)</p>
    <CardGrid :rows="rows.slice(0, 3)" :columns="3" flush actions-class="right-2 top-[18px]" @open="(r) => emit('toast', `Opened ${r.name}`)">
      <template #card="{ row }">
        <div><div class="h-1 bg-primary"></div><div class="p-3.5"><p class="min-h-7 text-[11px] text-muted-foreground">Live</p><p class="mt-2 text-sm font-semibold">{{ row.name }}</p></div></div>
      </template>
      <template #actions="{ row }">
        <Button variant="ghost" size="icon-sm" class="h-7 w-7" :aria-label="`Actions for ${row.name}`"><Icon name="EllipsisVertical" :size="15" /></Button>
      </template>
    </CardGrid>
  </div>
</template>
