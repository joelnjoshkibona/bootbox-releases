<script setup lang="ts">
import { DataTable, type DataColumn } from '@/components/app/data-table'
import { ListFooter } from '@/components/app/list-footer'
import { ListToolbar } from '@/components/app/list-toolbar'
import { useNow } from '@/components/app/refresh-button'
import { EmptyState } from '@/components/app/states'
import { StatusPill } from '@/components/app/status-pill'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tabs } from '@/components/ui/tabs'
import { useListQuery } from '@/app/composables/useListQuery'
import { api } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { payload } from '@/app/lib/payload'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import PhpCacheBanner from '@/modules/scheduled-tasks/pages/PhpCacheBanner.vue'
import SchedulerHealthBanner from '@/modules/scheduled-tasks/pages/SchedulerHealthBanner.vue'
import { formatDuration, relativeWhen, stamp, type ScheduledRun, type SchedulerHealth, type UpcomingTask } from '@/modules/scheduled-tasks/pages/scheduledTasks'
import UpcomingCard from '@/modules/scheduled-tasks/pages/UpcomingCard.vue'

/*
 * /:org/scheduled-tasks (not in the prototype): the scheduler's health, what runs next, and the history of runs.
 * Developer account only (ScheduledTasks.list). The health and upcoming list refresh every minute while the page is open;
 * the runs list is the standard list (search, filters, sort, URL state) with All / Running / Completed / Failed as the
 * quick view of the status filter.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const slug = computed(() => String(route.params.org))
const now = useNow()

const health = ref<SchedulerHealth | null>(null)
const upcoming = ref<UpcomingTask[] | null>(null)
const sideFailed = ref(false)

async function loadSide() {
  const [h, u] = await Promise.allSettled([api('/scheduled-tasks/health'), api('/scheduled-tasks/upcoming')])
  if (h.status === 'fulfilled') health.value = payload<SchedulerHealth>(h.value)
  if (u.status === 'fulfilled') upcoming.value = payload<{ data: UpcomingTask[] }>(u.value).data ?? []
  sideFailed.value = h.status === 'rejected' && u.status === 'rejected'
}

const list = useListQuery<ScheduledRun>('/scheduled-tasks/runs', {
  noun: t('scheduledTasks.noun'),
  sorts: [
    { value: 'started_at', label: t('scheduledTasks.sorts.started_at') },
    { value: 'duration_ms', label: t('scheduledTasks.sorts.duration_ms') },
    { value: 'status', label: t('scheduledTasks.sorts.status') },
    { value: 'task_key', label: t('scheduledTasks.sorts.task_key') },
    { value: 'task_type', label: t('scheduledTasks.sorts.task_type') },
  ],
  defaultSort: 'started_at',
  defaultOrder: 'desc',
  perPage: 25,
})

const STATUSES = ['running', 'completed', 'failed'] as const
const tabs = computed(() => [{ value: 'all', label: t('scheduledTasks.tabs.all') }, ...STATUSES.map((s) => ({ value: s, label: t(`scheduledTasks.tabs.${s}`) }))])
/** All / Running / Completed / Failed: the quick view of the status filter. A status filter from the dialog that is not exactly one of these selects no tab. */
const quick = computed({
  get: () => {
    const f = list.filters.value.status
    if (!f) return 'all'
    const only = f.operator === 'in' && Array.isArray(f.value) && f.value.length === 1 ? f.value[0] : f.operator === 'eq' && !Array.isArray(f.value) ? f.value : null
    return only !== null && (STATUSES as readonly string[]).includes(String(only)) ? String(only) : ''
  },
  set: (v: string) => list.setFilter('status', v === 'all' ? null : { operator: 'in', value: [v] }),
})

const columns = computed<DataColumn[]>(() => [
  { key: 'name', label: t('scheduledTasks.columns.task') },
  { key: 'task_type', label: t('scheduledTasks.columns.type') },
  { key: 'status', label: t('scheduledTasks.columns.status') },
  { key: 'started_at', label: t('scheduledTasks.columns.started') },
  { key: 'duration_ms', label: t('scheduledTasks.columns.duration'), align: 'right' },
  { key: 'error_message', label: t('scheduledTasks.columns.error'), class: 'max-w-[18rem]' },
])

const noRows = computed(() => !list.rows.value.length && !list.loading.value && !list.firstLoad.value)
const filtered = computed(() => list.activeCount.value > 0 || !!list.search.value)
const open = (r: ScheduledRun) => void router.push(orgPath(slug.value, `/scheduled-tasks/${r.id}`))
/** "Command · 3 h ago · 2.4 s": the duration is left out while the run has none. */
const cardMeta = (r: ScheduledRun) => [t(`scheduledTasks.type.${r.task_type}`), relativeWhen(t, r.started_at, now.value), r.duration_ms === null ? null : formatDuration(r.duration_ms)].filter(Boolean).join(' · ')
const startedTitle = (r: ScheduledRun) => stamp(r.started_at, locale.value)

// The scheduler's health and the upcoming list refresh every minute; a run that is still going refreshes the history too.
let timer: ReturnType<typeof setInterval> | null = null
onMounted(() => {
  void loadSide()
  timer = setInterval(() => {
    void loadSide()
    if (list.rows.value.some((r) => r.status === 'running')) list.refresh()
  }, 60_000)
})
onBeforeUnmount(() => timer && clearInterval(timer))
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex items-center gap-3">
      <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="CalendarClock" :size="20" /></span>
      <div class="min-w-0">
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('scheduledTasks.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('scheduledTasks.subtitle') }}</p>
      </div>
    </div>

    <SchedulerHealthBanner v-if="health" :health="health" :now="now" />
    <PhpCacheBanner v-if="health?.php_cache?.full" :cache="health.php_cache" />
    <UpcomingCard v-if="upcoming" :tasks="upcoming" :now="now" />
    <p v-if="sideFailed && !health && !upcoming" class="flex items-center gap-2 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" />{{ t('scheduledTasks.loadFailed') }}<Button variant="outline" size="sm" @click="loadSide">{{ t('scheduledTasks.retry') }}</Button></p>

    <div>
      <h3 class="text-sm font-semibold">{{ t('scheduledTasks.runs.title') }}</h3>
      <p class="text-xs text-muted-foreground">{{ t('scheduledTasks.runs.hint') }}</p>
    </div>
    <div class="-mb-1 max-w-full overflow-x-auto"><Tabs v-model="quick" :items="tabs" /></div>
    <ListToolbar :list="list" />

    <div v-if="list.error.value && !list.rows.value.length" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-10 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('scheduledTasks.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="list.load()">{{ t('scheduledTasks.retry') }}</Button>
    </div>
    <template v-else>
      <template v-if="noRows">
        <EmptyState v-if="filtered" variant="list" icon="SearchX" :title="t('scheduledTasks.empty.filtered')" :action="{ label: t('listToolbar.clearAll'), onClick: () => list.clearAll() }" />
        <EmptyState v-else size="lg" icon="CalendarClock" :title="t('scheduledTasks.empty.title')" :description="t('scheduledTasks.empty.hint')" />
      </template>
      <template v-else>
        <DataTable :rows="list.rows.value" :columns="columns" :loading="list.loading.value" row-key="id" min-width="900px" :row-label="(r) => r.name" @open="open">
          <template #cell-name="{ row }">
            <p class="truncate font-medium">{{ row.name }}</p>
            <p class="truncate text-xs text-muted-foreground">{{ row.schedule ?? row.cron_expression ?? '–' }}</p>
          </template>
          <template #cell-task_type="{ row }"><span class="inline-flex items-center gap-1.5 whitespace-nowrap text-muted-foreground"><Icon :name="row.task_type === 'announcement' ? 'Megaphone' : 'Terminal'" :size="14" />{{ t(`scheduledTasks.type.${row.task_type}`) }}</span></template>
          <template #cell-status="{ row }"><StatusPill :status="row.status" map="scheduledRun" /></template>
          <template #cell-started_at="{ row }"><span class="whitespace-nowrap text-muted-foreground" :title="startedTitle(row)">{{ relativeWhen(t, row.started_at, now) }}</span></template>
          <template #cell-duration_ms="{ row }"><span class="whitespace-nowrap">{{ formatDuration(row.duration_ms) }}</span></template>
          <template #cell-error_message="{ row }"><span class="line-clamp-1 break-all text-xs text-destructive" :title="row.error_message ?? undefined">{{ row.error_message ?? '' }}</span></template>
          <template #card="{ row }">
            <div class="grid gap-1">
              <div class="flex items-center justify-between gap-2">
                <p class="truncate text-sm font-medium">{{ row.name }}</p>
                <StatusPill :status="row.status" map="scheduledRun" />
              </div>
              <p class="truncate text-xs text-muted-foreground">{{ row.schedule ?? row.cron_expression ?? '–' }}</p>
              <p class="truncate text-xs text-muted-foreground" :title="startedTitle(row)">{{ cardMeta(row) }}</p>
              <p v-if="row.error_message" class="line-clamp-1 break-all text-xs text-destructive">{{ row.error_message }}</p>
            </div>
          </template>
        </DataTable>
        <ListFooter v-if="list.rows.value.length" :list="list" :loading="list.loading.value" />
      </template>
    </template>
  </div>
</template>
