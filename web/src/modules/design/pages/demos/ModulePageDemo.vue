<script setup lang="ts">
import { DeleteDialog } from '@/components/app/delete-dialog'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tabs } from '@/components/ui/tabs'
import { openModal } from '@/app/composables/useModal'
import { ref } from 'vue'

const tab = ref('o')
const openDelete = () => {
  const m = openModal(DeleteDialog, {
    name: 'Kibaha Shop',
    deps: [{ icon: 'Users', label: '1 user assigned here (assignments are removed)' }],
    onConfirm: () => {
      m.close()
      console.info('Deleted (demo)')
    },
  })
}
</script>

<template>
  <div class="grid gap-3 rounded-xl border bg-background p-3 text-sm">
    <p class="text-xs text-muted-foreground">Locations › Northern Zone › <span class="text-foreground">Arusha Branch</span></p>
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div class="flex items-center gap-3"><span class="grid h-11 w-11 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="Store" :size="20" /></span><div><p class="text-lg font-semibold leading-tight">Arusha Branch</p><p class="text-xs text-muted-foreground"><span class="font-mono">ARU-01</span> · Branch · Active</p></div></div>
      <div class="flex gap-1.5"><Button variant="ghost" size="sm"><Icon name="RefreshCw" :size="15" />Refresh</Button><Button variant="outline" size="sm"><Icon name="Pencil" :size="14" />Edit</Button><Button variant="outline" size="icon-sm" aria-label="More"><Icon name="EllipsisVertical" :size="15" /></Button></div>
    </div>
    <Tabs v-model="tab" :items="[{ value: 'o', label: 'Overview' }, { value: 'd', label: 'Details' }, { value: 'u', label: 'Users', count: 2 }, { value: 'h', label: 'History' }]" />
    <div class="flex flex-wrap gap-2"><Button size="sm" variant="outline" @click="console.info('Locations ship in a later phase')">Open the real page</Button><Button size="sm" variant="destructive" @click="openDelete"><Icon name="Trash2" :size="14" />Delete gate</Button></div>
  </div>
</template>
