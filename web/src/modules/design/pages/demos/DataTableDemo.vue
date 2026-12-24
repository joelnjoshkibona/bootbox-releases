<script setup lang="ts">
import { DataTable, type DataColumn } from '@/components/app/data-table'
import { Badge } from '@/components/ui/badge'

const columns: DataColumn[] = [
  { key: 'name', label: 'Respondent' },
  { key: 'duration', label: 'Duration', align: 'right' },
  { key: 'status', label: 'Status' },
]
const rows = [
  { id: 1, name: 'Amina Juma', duration: '12m 04s', status: 'Submitted', variant: 'secondary' as const },
  { id: 2, name: 'Baraka Mushi', duration: '15m 00s', status: 'Auto-submitted', variant: 'warning' as const },
]
</script>

<template>
  <DataTable :rows="rows" :columns="columns">
    <template #cell-status="{ row }"><Badge :variant="row.variant">{{ row.status }}</Badge></template>
  </DataTable>
</template>
