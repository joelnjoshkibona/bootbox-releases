<script setup lang="ts" generic="T extends DataRow">
import { DataTable, type DataColumn, type DataRow } from '@/components/app/data-table'
import { ListFooter } from '@/components/app/list-footer'
import type { SortOption } from '@/components/app/list-toolbar/types'
import { ListToolbar } from '@/components/app/list-toolbar'
import { EmptyState } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { defaultListFetcher, useListQuery, type ListResponse } from '@/app/composables/useListQuery'
import { logsClient, type LogKind } from '@/app/lib/logs'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

/*
 * One Logs list tab: the standard list for an endpoint: Refresh / Filters / Clear / Sort toolbar, a table with
 * cards on phones, the footer, a filtered or first-use empty state, and an error with Retry. State lives in the URL
 * (the page clears it when the tab changes). A row opens its details with ?back= so the details return to this tab.
 * Cells and the phone card come in through the cell-<key> and card slots.
 */
const props = defineProps<{
  endpoint: string
  noun: string
  sorts: SortOption[]
  columns: DataColumn[]
  minWidth?: string
  rowLabel: (row: T) => string
  /** The row's details path, or what opening a row does instead. */
  to?: (row: T) => string
  onRow?: (row: T) => void
  defaultSort?: string
  emptyIcon: string
  emptyTitle: string
  emptyHint: string
  filteredTitle: string
}>()
defineSlots<{
  card?: (p: { row: T }) => unknown
  actions?: (p: { row: T }) => unknown
  [cell: `cell-${string}`]: ((p: { row: T; value: unknown }) => unknown) | undefined
}>()

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

// the log lists come from the Logs client, so a backend adapter can supply them; anything else is a plain list.
const fetcher = (endpoint: string, query: Record<string, unknown>, signal: AbortSignal) => {
  const kind = /^\/logs\/(errors|requests|activity|archives)\/list$/.exec(endpoint)?.[1] as LogKind | undefined
  return (kind ? logsClient().list(kind, query, signal) : defaultListFetcher(endpoint, query, signal)) as Promise<ListResponse<T>>
}
const list = useListQuery<T>(props.endpoint, { noun: props.noun, sorts: props.sorts, defaultSort: props.defaultSort ?? 'created_at', defaultOrder: 'desc', perPage: 25, fetcher })

const noRows = computed(() => !list.rows.value.length && !list.loading.value && !list.firstLoad.value)
const filtered = computed(() => list.activeCount.value > 0 || !!list.search.value)
const open = (row: T) => (props.to ? void router.push({ path: props.to(row), query: { back: route.fullPath } }) : props.onRow?.(row))
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] gap-4">
    <ListToolbar :list="list" />
    <div v-if="list.error.value" class="grid h-32 place-items-center gap-2 rounded-xl border border-dashed text-sm text-muted-foreground" role="alert" data-testid="logs-error">
      <p>{{ t('logs.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="list.load()">{{ t('logs.retry') }}</Button>
    </div>
    <template v-else>
      <template v-if="noRows">
        <EmptyState v-if="filtered" variant="list" icon="SearchX" :title="filteredTitle" :action="{ label: t('listToolbar.clearAll'), onClick: () => (list.activeCount.value ? list.clearAll() : list.clearSearch()) }" />
        <EmptyState v-else size="lg" :icon="emptyIcon" :title="emptyTitle" :description="emptyHint" />
      </template>
      <template v-else>
        <DataTable :rows="list.rows.value" :columns="columns" :loading="list.loading.value" row-key="uuid" :min-width="minWidth" :row-label="rowLabel" @open="open">
          <template v-for="c in columns" :key="c.key" #[`cell-${c.key}`]="p"><slot :name="`cell-${c.key}`" v-bind="p">{{ p.value ?? '–' }}</slot></template>
          <template #card="p"><slot name="card" v-bind="p" /></template>
          <template v-if="$slots.actions" #actions="p"><slot name="actions" v-bind="p" /></template>
        </DataTable>
        <ListFooter v-if="list.rows.value.length" :list="list" :loading="list.loading.value" />
      </template>
    </template>
  </div>
</template>
