<script setup lang="ts">
/* eslint-disable vue/one-component-per-file -- the demo's sample host page and the tab another module adds */
import { defineComponent, h, ref } from 'vue'
import { addRecordModules } from '@/app/recordModules'
import { CoreModulePage, useExtraTabs, type DetailsTab } from '@/components/app/module-page'
import { openRecordTab } from '@/components/app/record-dialog'
import { Button } from '@/components/ui/button'

/*
 * A module adds a tab to another module's details page (defineModule({ extraTabs })). Here a sample "Stock" module
 * adds "Stock" to a sample host page: it sits before History, and opens the same way in a record dialog.
 */
const StockTab = defineComponent({
  props: { recordId: String, record: Object },
  setup: (p) => () =>
    h('div', { class: 'grid gap-2 text-sm', 'data-testid': 'extra-tab-stock' }, [
      h('p', { class: 'text-muted-foreground' }, `Added by another module, for ${p.recordId}.`),
      ...['Oil filter · 24', 'Fan belt · 3 (low)', 'Brake pads · 11'].map((row) => h('div', { class: 'rounded-md border px-3 py-2' }, row)),
    ]),
})
const own = (): DetailsTab[] => [
  { key: 'overview', label: 'Overview' },
  { key: 'users', label: 'Users' },
  { key: 'history', label: 'History' },
]
const HostPage = defineComponent({
  props: { embedId: String, embedTab: String },
  emits: ['update:embedTab', 'tabs', 'meta'],
  setup(p, { emit }) {
    const tabs = useExtraTabs('DesignHost', own)
    emit('tabs', tabs.value)
    emit('meta', { title: 'Arusha Branch' })
    return () => h(CoreModulePage, { tabs: tabs.value, activeTab: p.embedTab, bare: true, recordModule: 'DesignHost', uuid: p.embedId, record: { name: 'Arusha Branch' } }, { default: ({ tab }: { tab: string }) => h('p', { class: 'text-sm text-muted-foreground' }, `The host's own ${tab} tab.`) })
  },
})
addRecordModules([
  { key: 'DesignHost', path: 'design-host', label: 'locations.curtain.show', tabs: own().map(({ key }) => ({ key, label: `locations.tabs.${key}` })), page: HostPage, permission: '' },
  { key: 'DesignStock', extraTabs: [{ on: 'DesignHost.stock' as never, label: 'designDemo.extraTabs.stock', component: StockTab }] },
])

const tabs = useExtraTabs('DesignHost', own)
const active = ref('stock')
</script>

<template>
  <div class="grid gap-3">
    <CoreModulePage v-model:active-tab="active" :tabs="tabs" record-module="DesignHost" uuid="aru" :record="{ name: 'Arusha Branch' }" title="Arusha Branch">
      <template #default="{ tab }"><p class="text-sm text-muted-foreground">The host's own {{ tab }} tab.</p></template>
    </CoreModulePage>
    <Button variant="outline" size="sm" class="w-fit" @click="openRecordTab('DesignHost', 'aru', 'stock')">Open Arusha Branch · Stock in a dialog</Button>
  </div>
</template>
