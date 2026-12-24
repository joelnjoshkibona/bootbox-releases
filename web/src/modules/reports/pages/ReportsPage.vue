<script setup lang="ts">
import { ListCard, ListRows, type ListCardList, type ListColumn } from '@/components/app/list-card'
import { useClientList } from '@/components/app/list-toolbar/useClientList'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { orgPath } from '@/app/lib/menus'
import { computed, onBeforeUnmount, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { reportsClient } from '@/modules/reports/pages/client'
import type { CatalogRow } from '@/modules/reports/pages/report'

/*
 * /:org/reports (prototype ReportsPage): the reports the modules declare that this user may open, as one
 * ListCard (the top-bar search, a Module filter, sort by name). A row opens the report viewer.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const slug = computed(() => String(route.params.org))

const reports = shallowRef<CatalogRow[]>([])
const loading = ref(true)
const failed = ref(false)
const updatedAt = ref(Date.now())
let ctrl: AbortController | null = null
async function load() {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  loading.value = true
  try {
    reports.value = await reportsClient.catalog(c.signal)
    failed.value = false
    updatedAt.value = Date.now()
  } catch {
    if (!c.signal.aborted) failed.value = true
  } finally {
    if (ctrl === c) loading.value = false
  }
}
void load()
onBeforeUnmount(() => ctrl?.abort())

const modules = computed(() => [...new Set(reports.value.map((r) => r.module))].sort())
const client = useClientList<CatalogRow>({
  noun: t('reports.noun'),
  rows: reports,
  query: () => String(route.query.search ?? ''),
  search: (r, q) => `${r.name} ${r.description} ${r.module}`.toLowerCase().includes(q),
  sorts: [{ value: 'name', label: t('reports.sorts.name'), get: (r) => r.name.toLowerCase() }],
  fields: [{ key: 'module', label: t('reports.filters.module'), type: 'select', get: (r) => r.module, options: [] }],
})
/* The catalog is the server's: Refresh reloads it, and the Module filter offers the modules it holds. */
const list = {
  ...client,
  fields: computed(() => [{ key: 'module', label: t('reports.filters.module'), type: 'select' as const, options: modules.value.map((m) => ({ value: m, label: m })) }]),
  loading: computed(() => loading.value),
  updatedAt: computed(() => updatedAt.value),
  firstLoad: computed(() => !reports.value.length && !failed.value),
  refresh: () => void load(),
  clearSearch: () => void router.replace({ query: { ...route.query, search: undefined } }),
} satisfies ListCardList

const columns: ListColumn<CatalogRow>[] = [
  { key: 'name', label: t('reports.columns.report'), identity: true, priority: 1, min: 240, text: (r) => r.name },
  { key: 'module', label: t('reports.columns.module'), priority: 2, min: 110, fold: 'badge', text: (r) => r.module, variant: () => 'outline' },
  { key: 'fields', label: t('reports.columns.fields'), priority: 3, min: 100, fold: 'meta', text: (r) => t('reports.fields', { n: r.fields }) },
]
const open = (r: CatalogRow) => void router.push(orgPath(slug.value, `/reports/${r.key}`))
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="reports-page">
    <div>
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('reports.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('reports.subtitle') }}</p>
    </div>
    <div v-if="failed && !reports.length" class="grid h-32 place-items-center gap-2 rounded-xl border border-dashed text-sm text-muted-foreground" role="alert">
      <p>{{ t('reports.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="load"><Icon name="RotateCw" :size="14" />{{ t('reports.retry') }}</Button>
    </div>
    <ListCard v-else :list="list">
      <ListRows :list="list" :rows="client.rows.value" :columns="columns" :row-key="(r) => r.key" :base-meta="(r) => r.description" :empty="reports.length ? t('reports.empty') : t('reports.none')" @open="open">
        <template #icon><span class="grid h-9 w-9 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="ChartColumn" :size="16" /></span></template>
      </ListRows>
    </ListCard>
  </div>
</template>
