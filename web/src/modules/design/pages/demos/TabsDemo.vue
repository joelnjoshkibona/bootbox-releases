<script setup lang="ts">
import { Tabs } from '@/components/ui/tabs'
import { ref } from 'vue'

const tab = ref('r')
// too many to fit scroll sideways with faded edges and More; ← → Home End move and open.
const many = ['Overview', 'Details', 'Users', 'Stock', 'Transfers', 'Costs', 'Documents', 'Approvals', 'History'].map((label) => ({ value: label.toLowerCase(), label, count: label === 'Users' ? 12 : undefined }))
const tab2 = ref('history')
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] gap-3">
    <Tabs v-model="tab" :items="[{ value: 'q', label: 'Questions' }, { value: 'r', label: 'Responses', count: 142 }, { value: 's', label: 'Settings' }]" />
    <div class="max-w-[360px]"><Tabs v-model="tab2" :items="many" /></div>
  </div>
</template>
