<script setup lang="ts">
import { DataTable, type DataColumn } from '@/components/app/data-table'
import { KpiTile } from '@/components/app/kpi-tile'
import { ListFooter } from '@/components/app/list-footer'
import { ListToolbar } from '@/components/app/list-toolbar'
import { EmptyState } from '@/components/app/states'
import { StatusPill } from '@/components/app/status-pill'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tabs } from '@/components/ui/tabs'
import { Tooltip } from '@/components/ui/tooltip'
import { useListQuery } from '@/app/composables/useListQuery'
import { orgPath } from '@/app/lib/menus'
import { anyActive, queueClient, filterFromQuick, formatDuration, formatStamp, getQueueStats, quickFromFilter, STATUS_ICON, type QueueRun, type QueueStats } from '@/app/lib/queue'
import { whenParts } from '@/app/lib/relativeTime'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { runLocation, useRetryRun } from '@/modules/queue/pages/useRetryRun'

/*
 * /:org/queue (not in the prototype): the platform's background jobs, across every organization. KPI strip, quick
 * status tabs (the `status` filter), then the standard list. Rows still PENDING or RUNNING refresh every 5 s, the KPIs with them.
 * Retry on a failed row needs QueueManager.create and asks first.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const slug = computed(() => String(route.params.org))

const stats = ref<QueueStats | null>(null)
let statsCtrl: AbortController | null = null
function loadStats() {
  statsCtrl?.abort()
  const c = (statsCtrl = new AbortController())
  getQueueStats(c.signal)
    .then((s) => {
      if (!c.signal.aborted) stats.value = s
    })
    .catch(() => {
      /* the KPIs keep their last numbers; the list reports its own failure */
    })
}

const list = useListQuery<QueueRun>('/queue-manager/runs', {
  noun: t('queue.noun'),
  sorts: [
    { value: 'created_at', label: t('queue.sorts.created_at') },
    { value: 'queued_at', label: t('queue.sorts.queued_at') },
    { value: 'started_at', label: t('queue.sorts.started_at') },
    { value: 'completed_at', label: t('queue.sorts.completed_at') },
    { value: 'duration_ms', label: t('queue.sorts.duration_ms') },
    { value: 'attempts', label: t('queue.sorts.attempts') },
    { value: 'status', label: t('queue.sorts.status') },
  ],
  defaultSort: 'created_at',
  defaultOrder: 'desc',
  perPage: 25,
  // the KPIs and tab counts are re-read with every load of the list (Refresh, the 5 s check, a new filter)
  fetcher: (_endpoint, query, signal) => {
    loadStats()
    return queueClient().runs(query, signal)
  },
})

const canRetry = computed(() => auth.can('QueueManager.create'))

/* All · Pending · Running · Completed · Failed: the quick view of the `status` filter (counts are all time) */
const counts = computed(() => stats.value?.status_counts)
const tabs = computed(() => [
  { value: 'all', label: t('queue.tabs.all'), count: stats.value?.total_runs },
  { value: 'PENDING', label: t('queue.tabs.pending'), count: counts.value?.PENDING },
  { value: 'RUNNING', label: t('queue.tabs.running'), count: counts.value?.RUNNING },
  { value: 'COMPLETED', label: t('queue.tabs.completed'), count: counts.value?.COMPLETED },
  { value: 'FAILED', label: t('queue.tabs.failed'), count: counts.value?.FAILED },
])
const quick = computed({
  get: () => quickFromFilter(list.filters.value.status),
  set: (v: string) => list.setFilter('status', filterFromQuick(v)),
})

const columns = computed<DataColumn[]>(() => [
  { key: 'job', label: t('queue.columns.job') },
  { key: 'status', label: t('queue.columns.status') },
  { key: 'attempts', label: t('queue.columns.attempts'), align: 'right' },
  { key: 'duration_ms', label: t('queue.columns.duration'), align: 'right' },
  { key: 'queued_at', label: t('queue.columns.queued') },
  { key: 'error_message', label: t('queue.columns.error') },
])

const label = (r: QueueRun) => r.job_type_label || t('queue.unknownJob')
const queued = (r: QueueRun) => {
  if (!r.queued_at) return '–'
  const p = whenParts(r.queued_at)
  return t(`queue.when.${p.key}`, 'n' in p ? { n: p.n } : {})
}
const absolute = (iso: string | null) => (iso ? formatStamp(iso, locale.value) : '')

const noRows = computed(() => !list.rows.value.length && !list.loading.value && !list.firstLoad.value)
const filtered = computed(() => list.activeCount.value > 0 || !!list.search.value)

// Rows that are still moving refresh themselves (and the KPIs with them), so a job turns Completed without a click.
let timer: ReturnType<typeof setInterval> | null = null
onMounted(() => {
  timer = setInterval(() => {
    if (anyActive(list.rows.value)) list.refresh()
  }, 5000)
})
onBeforeUnmount(() => {
  if (timer) clearInterval(timer)
  statsCtrl?.abort()
})

const here = () => route.fullPath
const { retry } = useRetryRun(here)
// a job with its own page (a report run) opens it; any other its details
const open = (r: QueueRun) => void router.push(r.page ? orgPath(slug.value, `/${r.page}`) : runLocation(slug.value, r.uuid, here()))
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex items-center gap-3">
      <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="ListOrdered" :size="20" /></span>
      <div class="min-w-0">
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('queue.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('queue.subtitle') }}</p>
      </div>
    </div>

    <div class="grid grid-cols-2 gap-2 lg:grid-cols-4 [&>*]:min-w-0" data-testid="queue-kpis">
      <KpiTile :label="t('queue.kpi.pending')" :value="stats?.status_counts.PENDING ?? 0" icon="Clock" :hint="t('queue.kpi.pendingHint')" />
      <KpiTile :label="t('queue.kpi.running')" :value="stats?.status_counts.RUNNING ?? 0" icon="Activity" :hint="t('queue.kpi.runningHint')" :delay="60" />
      <KpiTile :label="t('queue.kpi.failed')" :value="stats?.status_counts_24h.FAILED ?? 0" icon="CircleX" :tone="stats?.status_counts_24h.FAILED ? 'danger' : 'default'" :hint="t('queue.kpi.failedHint', { n: stats?.status_counts.FAILED ?? 0 })" :delay="120" />
      <KpiTile :label="t('queue.kpi.completed')" :value="stats?.status_counts_24h.COMPLETED ?? 0" icon="CircleCheck" :hint="stats?.avg_duration_ms != null ? t('queue.kpi.completedHint', { duration: formatDuration(stats.avg_duration_ms) }) : t('queue.kpi.completedHintNone')" :delay="180" />
    </div>

    <div class="-mb-1 max-w-full overflow-x-auto"><Tabs v-model="quick" :items="tabs" /></div>
    <ListToolbar :list="list" />

    <div v-if="list.error.value && !list.rows.value.length" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-10 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('queue.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="list.load()">{{ t('queue.reload') }}</Button>
    </div>
    <template v-else>
      <template v-if="noRows">
        <EmptyState v-if="filtered" variant="list" icon="SearchX" :title="t('queue.empty.filtered')" :action="{ label: t('listToolbar.clearAll'), onClick: () => list.clearAll() }" />
        <EmptyState v-else size="lg" icon="ListOrdered" :title="t('queue.empty.title')" :description="t('queue.empty.hint')" />
      </template>
      <template v-else>
        <DataTable :rows="list.rows.value" :columns="columns" :loading="list.loading.value" row-key="uuid" min-width="980px" :row-label="label" @open="open">
          <template #cell-job="{ row }">
            <div class="min-w-0">
              <p :class="['truncate font-medium', !row.job_type_label && 'text-muted-foreground']">{{ label(row) }}</p>
              <p v-if="row.job_type_key" class="truncate font-mono text-xs text-muted-foreground">{{ row.job_type_key }}</p>
            </div>
          </template>
          <template #cell-status="{ row }">
            <StatusPill :status="row.status" map="queueRun"><Icon :name="STATUS_ICON[row.status]" :size="11" :class="row.status === 'RUNNING' && 'animate-spin'" />{{ t(`queue.status.${row.status}`) }}</StatusPill>
          </template>
          <template #cell-attempts="{ row }"><span class="whitespace-nowrap">{{ row.attempts }}</span></template>
          <template #cell-duration_ms="{ row }"><span class="whitespace-nowrap text-muted-foreground">{{ formatDuration(row.duration_ms) }}</span></template>
          <template #cell-queued_at="{ row }"><span class="whitespace-nowrap text-muted-foreground" :title="absolute(row.queued_at)">{{ queued(row) }}</span></template>
          <template #cell-error_message="{ row }"><span class="line-clamp-1 max-w-[18rem] text-xs text-muted-foreground" :title="row.error_message ?? undefined">{{ row.error_message || '–' }}</span></template>
          <template #card="{ row }">
            <div class="grid gap-1">
              <div class="flex items-center justify-between gap-2">
                <p :class="['truncate text-sm font-medium', !row.job_type_label && 'text-muted-foreground']">{{ label(row) }}</p>
                <StatusPill :status="row.status" map="queueRun"><Icon :name="STATUS_ICON[row.status]" :size="11" :class="row.status === 'RUNNING' && 'animate-spin'" />{{ t(`queue.status.${row.status}`) }}</StatusPill>
              </div>
              <p v-if="row.job_type_key" class="truncate font-mono text-xs text-muted-foreground">{{ row.job_type_key }}</p>
              <p class="truncate text-xs text-muted-foreground" :title="absolute(row.queued_at)">{{ queued(row) }} · {{ t('queue.attempts', { n: row.attempts }, row.attempts) }} · {{ formatDuration(row.duration_ms) }}</p>
              <p v-if="row.error_message" class="truncate text-xs text-destructive/90">{{ row.error_message }}</p>
            </div>
          </template>
          <template v-if="canRetry" #actions="{ row }">
            <Tooltip v-if="row.can_retry" :content="t('queue.retry')" side="left">
              <Button variant="ghost" size="icon-sm" :aria-label="t('queue.retryJob', { job: label(row) })" data-testid="queue-retry" @click="retry({ uuid: row.uuid, label: label(row) })">
                <Icon name="RotateCw" :size="15" />
              </Button>
            </Tooltip>
          </template>
        </DataTable>
        <ListFooter v-if="list.rows.value.length" :list="list" :loading="list.loading.value" />
      </template>
    </template>
  </div>
</template>
