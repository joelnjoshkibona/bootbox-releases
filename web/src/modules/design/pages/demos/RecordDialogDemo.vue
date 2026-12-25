<script setup lang="ts">
import { defineComponent, h } from 'vue'
import { addRecordModule } from '@/app/recordModules'
import { openRecordTab } from '@/components/app/record-dialog'
import { RecordLink } from '@/components/app/record-link'
import { Button } from '@/components/ui/button'

/*
 * Record dialog and RecordLink (a related link opens the record's details page in a dialog). The demo registers a sample module whose page draws one tab; in the app a
 * module declares `path`, `tabs` and `page` in defineModule and its links open its own details page.
 */
const TABS = ['Overview', 'Details', 'Users', 'Stock', 'Transfers', 'Costs', 'Documents', 'History']
const SamplePage = defineComponent({
  props: { embedId: String, embedTab: String },
  emits: ['update:embedTab', 'tabs', 'meta'],
  setup(p, { emit }) {
    emit('tabs', TABS.map((label, i) => ({ key: label.toLowerCase(), label, count: i === 2 ? 12 : null })))
    emit('meta', { title: p.embedId === 'nth' ? 'Northern Zone' : 'Arusha Branch' })
    return () =>
      h('div', { class: 'grid gap-3 text-sm' }, [
        h('p', { class: 'text-muted-foreground' }, `The ${p.embedTab} tab, exactly as on the details page.`),
        p.embedId !== 'nth' ? h(Button, { variant: 'outline', size: 'sm', class: 'w-fit', onClick: () => openRecordTab('DesignSample', 'nth', 'users') }, () => 'Open Northern Zone · Users on top') : null,
        ...Array.from({ length: 14 }, () => h('div', { class: 'h-10 rounded-md bg-muted/60' })),
      ])
  },
})
addRecordModule({ key: 'DesignSample', path: 'design-sample', label: 'locations.curtain.show', page: SamplePage, permission: '' })
</script>

<template>
  <div class="flex flex-wrap items-center gap-3 text-sm">
    <Button variant="outline" size="sm" @click="openRecordTab('DesignSample', 'aru', 'users')">Open Arusha Branch · Users</Button>
    <span>Parent: <RecordLink module="DesignSample" permission="" :value="{ id: 'aru', label: 'Arusha Branch', sub: 'ARU-01' }" /></span>
    <!-- a module with no details page keeps the side-sheet preview -->
    <span>Owner: <RecordLink module="DesignUser" permission="" :value="{ id: 'amina', label: 'Amina Juma', sub: 'Owner' }" /></span>
  </div>
</template>
