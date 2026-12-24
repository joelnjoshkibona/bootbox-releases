<script setup lang="ts">
import { intl } from '@/app/i18n'
import { EmptyState, Skeleton } from '@/components/app/states'
import { StatusPill } from '@/components/app/status-pill'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { Tabs } from '@/components/ui/tabs'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { orgPath } from '@/app/lib/menus'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { reportsClient } from '@/modules/reports/pages/client'
import { fileSize } from '@/app/lib/numbers'
import { type ReportRun, type RunsTab } from '@/modules/reports/pages/report'
import { daysLeft, downloadRun, formatIcon, isWorking } from '@/modules/reports/pages/runs'

/*
 * My exports and reports (the avatar menu): the user's own runs, newest first, in three tabs: Running (with
 * its progress), Ready (rows, size, days kept and Download) and Failed (failed, canceled or expired). A row opens its
 * job page. While anything runs the page follows it.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const slug = computed(() => String(route.params.org))
usePageTitle(() => t('reports.mine.title'))

const TABS: RunsTab[] = ['running', 'ready', 'failed']
const tab = ref<RunsTab>(TABS.includes(route.query.tab as RunsTab) ? (route.query.tab as RunsTab) : 'ready')
const rows = ref<ReportRun[] | null>(null)
const counts = ref<Record<RunsTab, number>>({ running: 0, ready: 0, failed: 0 })
const page = ref(1)
const lastPage = ref(1)
const failed = ref(false)
const keepDays = computed(() => rows.value?.[0]?.keep_days ?? 7)
const items = computed(() => TABS.map((value) => ({ value, label: t(`reports.mine.tabs.${value}`), count: counts.value[value] })))

let ctrl: AbortController | null = null
let timer: ReturnType<typeof setTimeout> | undefined
async function load(more = false, quiet = false) {
  ctrl?.abort()
  clearTimeout(timer)
  const c = (ctrl = new AbortController())
  if (!more && !quiet) {
    rows.value = null
    page.value = 1
  }
  failed.value = false
  try {
    const r = await reportsClient.myRuns(tab.value, more ? page.value + 1 : quiet ? 1 : page.value, c.signal)
    if (c.signal.aborted) return
    rows.value = more ? [...(rows.value ?? []), ...r.data] : r.data
    counts.value = r.counts
    page.value = r.meta.page
    lastPage.value = r.meta.last_page
  } catch {
    if (c.signal.aborted) return
    failed.value = true
    if (!quiet) rows.value = []
  }
  // Follows what is running, so a run moves to Ready by itself.
  if (!c.signal.aborted && counts.value.running > 0) timer = setTimeout(() => void load(false, true), 3000)
}
watch(tab, (v) => {
  void router.replace({ query: { ...route.query, tab: v } })
  void load()
}, { immediate: true })
onBeforeUnmount(() => {
  ctrl?.abort()
  clearTimeout(timer)
})

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString(intl(locale.value), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '')
const open = (run: ReportRun) => router.push(orgPath(slug.value, `/reports/runs/${run.uuid}`))
const busy = ref<string | null>(null)
async function download(run: ReportRun) {
  busy.value = run.uuid
  try {
    await downloadRun(run, t)
  } finally {
    busy.value = null
  }
}
</script>

<template>
  <div class="page-narrow grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="my-runs-page">
    <div>
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('reports.mine.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('reports.mine.subtitle', { n: keepDays }) }}</p>
    </div>
    <div class="-mb-1 max-w-full overflow-x-auto"><Tabs v-model="tab" :items="items" /></div>
    <Transition name="xfade" mode="out-in">
      <Skeleton v-if="rows === null" />
      <EmptyState v-else-if="!rows.length" :icon="failed ? 'TriangleAlert' : 'FileDown'" :title="failed ? t('reports.mine.loadFailed') : t(`reports.mine.empty.${tab}`)" />
      <Card v-else class="overflow-hidden">
        <ul class="divide-y" data-testid="my-runs-list">
          <li v-for="run in rows" :key="run.uuid" class="flex items-center gap-3 px-4 py-3">
            <button type="button" class="flex min-w-0 flex-1 items-start gap-3 text-left" @click="open(run)">
              <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon :name="run.type === 'bulk' ? 'ListChecks' : formatIcon(run.format)" :size="17" /></span>
              <span class="grid min-w-0 flex-1 gap-0.5">
                <span class="truncate font-medium hover:underline">{{ run.title }}</span>
                <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                  <span v-if="run.number" class="tnum font-mono">{{ run.number }}</span>
                  <StatusPill :status="run.status" map="reportRun" />
                  <span class="tnum">{{ when(run.created_at) }}</span>
                  <span v-if="run.status === 'completed' && run.type === 'bulk' && run.result" class="tnum">{{ t('reports.run.bulk.done', { n: (run.result.done ?? 0).toLocaleString(intl()) }) }}</span>
                  <template v-else-if="run.status === 'completed' && run.result">
                    <span class="tnum">{{ t('reports.run.rows', { n: run.result.rows.toLocaleString(intl()) }, run.result.rows) }} · {{ fileSize(run.result.size ?? 0, locale) }}</span>
                    <span v-if="daysLeft(run) !== null" class="tnum">{{ t('reports.mine.daysLeft', { n: daysLeft(run) }, daysLeft(run) ?? 0) }}</span>
                  </template>
                </span>
                <span v-if="isWorking(run) && run.progress !== null" class="mt-1 h-1.5 max-w-60 overflow-hidden rounded-full bg-muted" role="progressbar" :aria-valuenow="run.progress" aria-valuemin="0" aria-valuemax="100" :aria-label="t('reports.run.progress', { n: run.progress })">
                  <span class="block h-full rounded-full bg-primary transition-[width] duration-500" :style="{ width: `${run.progress}%` }" />
                </span>
              </span>
            </button>
            <Button v-if="run.status === 'completed' && run.type !== 'bulk'" size="sm" variant="outline" :disabled="busy === run.uuid" :aria-label="`${t('reports.run.download')}: ${run.title}`" data-testid="my-run-download" @click="download(run)"><Icon name="Download" :size="15" /><span class="hidden sm:inline">{{ t('reports.run.download') }}</span></Button>
          </li>
        </ul>
        <div v-if="page < lastPage" class="border-t p-2 text-center"><Button variant="ghost" size="sm" @click="load(true)">{{ t('reports.mine.more') }}</Button></div>
      </Card>
    </Transition>
  </div>
</template>
