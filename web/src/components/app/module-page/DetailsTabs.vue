<script setup lang="ts">
import { Tabs } from '@/components/ui/tabs'
import { computed } from 'vue'
import type { DetailsTab } from '@/components/app/module-page/types'
import { useTabQuery } from '@/components/app/module-page/useTabQuery'

/*
 * Details tabs: Overview first, History last; state in ?tab= (no nested routes, no curtain).
 * Controlled with v-model:activeTab when the page keeps the tab itself; otherwise bound to the URL.
 * Too many to fit scroll sideways, with faded edges and More (Tabs).
 */
const props = defineProps<{ tabs: DetailsTab[]; activeTab?: string }>()
const emit = defineEmits<{ 'update:activeTab': [value: string] }>()

const fromUrl = useTabQuery(() => props.tabs.map((t) => t.key))
const current = computed({
  get: () => props.activeTab ?? fromUrl.value,
  set: (v: string) => {
    if (props.activeTab === undefined) fromUrl.value = v
    emit('update:activeTab', v)
  },
})
const items = computed(() => props.tabs.map((t) => ({ value: t.key, label: t.label, count: t.count })))
</script>

<template>
  <div class="min-w-0 max-w-full"><Tabs v-model="current" :items="items" /></div>
</template>
