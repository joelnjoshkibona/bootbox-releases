<script setup lang="ts">
import { intl } from '@/app/i18n'
import { BackButton } from '@/components/app/back-button'
import { Skeleton } from '@/components/app/states'
import { StatusPill } from '@/components/app/status-pill'
import { toast } from '@/components/app/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { ApiError } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { reportsClient } from '@/modules/reports/pages/client'
import { fileSize } from '@/app/lib/numbers'
import { type ReportRun } from '@/modules/reports/pages/report'
import { daysLeft, downloadRun, formatIcon, isWorking, type RunPageClient } from '@/modules/reports/pages/runs'
import { NotSavedYet } from '@/app/lib/held'

/*
 * An export's page (the run's page, for report exports): the header with the report and view, the format and the
 * status, Run again or Cancel (an export while it waits or runs, a batch only while it waits: its action is done in
 * one step); while it runs, its progress and "you can leave this page"; done, the file with its rows,
 * size and the day it is deleted, Download, and its first rows; failed, a summary in words then one line per
 * problem; expired, when it was deleted
 * and Run again; and "What was asked". It follows the run until it ends. A run is its requester's own; anyone else's
 * is not found.
 * a batch (type `bulk`, a bulk action over All that match or more than 100 rows) has the same page: its action
 * and rows, then what was done and what was skipped, with why.
 * `client` stands in for the API where there is none (the Design page's demo); the app passes nothing.
 */
const props = defineProps<{ client?: RunPageClient }>()
const client = () => props.client ?? reportsClient
const downloader = () => props.client?.download ?? downloadRun

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const slug = computed(() => String(route.params.org))
const uuid = computed(() => String(route.params.uuid ?? ''))

const run = shallowRef<ReportRun | null>(null)
const failed = ref<null | 404 | 0>(null)
let ctrl: AbortController | null = null
let timer: ReturnType<typeof setTimeout> | undefined
const bulk = computed(() => run.value?.type === 'bulk' || run.value?.type === 'import')
const isImport = computed(() => run.value?.type === 'import')
/** A batch's words, or an import's where they differ ("12 imported", "These rows were not imported:"). */
const bw = (key: string, values: Record<string, unknown> = {}) => t(`reports.run.${run.value?.type === 'import' ? 'import' : 'bulk'}.${key}`, values)
const working = computed(() => isWorking(run.value))
const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '–')
const left = computed(() => (run.value ? daysLeft(run.value) : null))
/** The runs that make a file: a report's view and a list's export. They stop when canceled and can run again. */
const EXPORTS = ['view', 'list']
const cancelable = computed(() => run.value?.mine !== false && (run.value?.status === 'pending' || (run.value?.status === 'running' && EXPORTS.includes(run.value.type))))
/** What went wrong, one line per problem (a run may report several, one per line). */
const problems = computed(() => (run.value?.error_message ?? '').split('\n').map((x) => x.trim()).filter(Boolean))

async function load(quiet = false) {
  ctrl?.abort()
  clearTimeout(timer)
  const c = (ctrl = new AbortController())
  if (!quiet) failed.value = null
  try {
    const r = await client().showRun(uuid.value, c.signal)
    if (c.signal.aborted) return
    run.value = r
    failed.value = null
  } catch (e) {
    if (!c.signal.aborted && !quiet) failed.value = e instanceof ApiError && e.status === 404 ? 404 : 0
  }
  // Follows the run until it ends ("you can leave this page"; the notification says when it is ready).
  if (!c.signal.aborted && working.value) timer = setTimeout(() => void load(true), 2000)
}
watch(uuid, () => {
  run.value = null
  void load()
}, { immediate: true })
onBeforeUnmount(() => {
  ctrl?.abort()
  clearTimeout(timer)
})
usePageTitle(() => run.value?.title ?? null)

/** The report it ran, for the breadcrumb. A list's export, a batch and an import have none. */
const reportName = computed(() => (bulk.value ? '' : String(run.value?.params.report_name ?? run.value?.report ?? '')))
const reportPath = computed(() => (run.value?.report ? orgPath(slug.value, `/reports/${run.value.report}`) : orgPath(slug.value, '/reports')))
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '–')
/* A field in words: the report's own label for it, else its code read as words (a list's export knows no labels). */
const fieldLabels = shallowRef<Record<string, string>>({})
const fieldName = (key: string) => fieldLabels.value[key] ?? key.replace(/^.*\./, '').replace(/_(id|uuid)$/, '').replace(/_/g, ' ')
watch(() => (run.value?.type === 'view' ? run.value.report : null), async (key) => {
  fieldLabels.value = {}
  if (!key || props.client) return
  const def = await reportsClient.definition(key).catch(() => null) // the page reads without it (the report may be gone)
  if (def && run.value?.report === key) fieldLabels.value = Object.fromEntries(def.fields.map((f) => [f.key, f.label]))
}, { immediate: true })
const took = computed(() => {
  const r = run.value
  if (!r?.created_at || !r.finished_at) return null
  const s = Math.max(0, Math.round((Date.parse(r.finished_at) - Date.parse(r.created_at)) / 1000))
  return s < 60 ? t('reports.run.seconds', { n: s }, s) : t('reports.run.minutes', { n: Math.round(s / 60) }, Math.round(s / 60))
})

/** "What was asked": every parameter in words. */
const asked = computed<[string, string][]>(() => {
  const p = (run.value?.params ?? {}) as Record<string, unknown>
  const finished: [string, string] = [t('reports.run.finished'), run.value?.finished_at ? `${when(run.value.finished_at)}${took.value ? ` · ${took.value}` : ''}` : '–']
  if (run.value?.type === 'import')
    return [
      [t('reports.run.import.file'), String(run.value.result?.file ?? p.module ?? '')],
      [t('reports.run.import.ifExists'), t(p.exists === 'update' ? 'reports.run.import.update' : 'reports.run.import.skip')],
      [t('reports.run.import.ifWrong'), t(p.wrong === 'skip' ? 'reports.run.import.skip' : 'reports.run.import.nothing')],
      [t('reports.run.asked'), when(run.value?.created_at ?? null)],
      finished,
    ]
  if (bulk.value)
    return [
      [t('reports.run.bulk.action'), String(p.label ?? p.action ?? '')],
      [t('reports.run.bulk.which'), t(`reports.run.bulk.which_${p.mode === 'filter' ? 'filter' : 'ids'}`)],
      [t('reports.run.bulk.rows'), Number(p.rows ?? 0).toLocaleString(intl())],
      [t('reports.run.asked'), when(run.value?.created_at ?? null)],
      finished,
    ]
  const list = (v: unknown) => (Array.isArray(v) && v.length ? v.map((k) => fieldName(String(k))).join(', ') : t('reports.run.none'))
  // a list's export keeps the list's view itself (its filters, its sort and its fixed parent), not a saved view's name
  if (run.value?.type === 'list') {
    const v = (p.view ?? {}) as { filters?: Record<string, { value?: unknown }>; params?: { sort?: string; order?: string }; scope?: string[] }
    const own = Object.keys(v.filters ?? {}).filter((k) => k !== 'search' && !(v.scope ?? []).includes(k))
    const term = v.filters?.search?.value
    // a list exported as it stands has no sort: the server then sends `params: []`, and an array's `sort` is a function
    const sort = typeof v.params?.sort === 'string' ? v.params.sort : ''
    return [
      [t('reports.run.list'), String(p.file ?? '')],
      [t('reports.run.format'), t(`reports.export.${String(p.format ?? 'csv')}`)],
      [t('reports.run.filters'), own.length || term ? [...own.map(fieldName), ...(term ? [`“${String(term)}”`] : [])].join(', ') : t('reports.run.none')],
      [t('reports.run.sort'), sort ? `${fieldName(sort)}${v.params?.order === 'desc' ? ' ↓' : ' ↑'}` : t('reports.run.none')],
      [t('reports.run.asked'), when(run.value?.created_at ?? null)],
      finished,
    ]
  }
  const filters = Object.keys((p.filters as object) ?? {}).filter((k) => k !== 'search')
  const search = ((p.filters as Record<string, { value?: unknown }>) ?? {}).search?.value
  const aggs = Object.entries((p.aggs as Record<string, string>) ?? {}).filter(([, a]) => a).map(([k, a]) => `${t(`reports.agg.${a}`)} · ${fieldName(k)}`)
  return [
    [t('reports.run.report'), String(p.report_name ?? p.report ?? '')],
    [t('reports.run.view'), typeof p.view === 'string' && p.view ? p.view : t('reports.run.unsaved')],
    [t('reports.run.format'), t(`reports.export.${String(p.format ?? 'csv')}`)],
    [t('reports.run.filters'), filters.length || search ? [...filters.map(fieldName), ...(search ? [`“${String(search)}”`] : [])].join(', ') : t('reports.run.none')],
    [t('reports.run.columns'), list(p.cols)],
    [t('reports.run.grouping'), (p.group ? fieldName(String(p.group)) : '') || t('reports.run.none')],
    [t('reports.run.totals'), aggs.length ? aggs.join(', ') : t('reports.run.none')],
    [t('reports.run.asked'), when(run.value?.created_at ?? null)],
    [t('reports.run.finished'), run.value?.finished_at ? `${when(run.value.finished_at)}${took.value ? ` · ${took.value}` : ''}` : '–'],
  ]
})

const busy = ref(false)
async function download() {
  if (!run.value) return
  busy.value = true
  try {
    await downloader()(run.value, t)
  } finally {
    busy.value = false
  }
}
async function again() {
  if (!run.value) return
  busy.value = true
  try {
    const next = await client().rerun(run.value.uuid)
    toast(t('reports.export.started'), t('reports.export.startedBody'), 'Clock')
    await router.push(orgPath(slug.value, `/reports/runs/${next.uuid}`))
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('reports.export.failed'), { description: e instanceof ApiError ? e.message : '', icon: 'TriangleAlert', tone: 'danger' })
  } finally {
    busy.value = false
  }
}
async function cancel() {
  if (!run.value) return
  busy.value = true
  try {
    run.value = await client().cancelRun(run.value.uuid)
    toast(t('reports.run.canceled'), run.value.title, 'CircleX')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('reports.run.cancelFailed'), { description: e instanceof ApiError ? e.message : '', icon: 'TriangleAlert', tone: 'danger' })
    void load(true)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div v-if="failed !== null" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="FileX" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ failed === 404 ? t('reports.run.notFound') : t('reports.run.loadFailed') }}</h2>
    <p class="text-sm text-muted-foreground">{{ failed === 404 ? t('reports.run.notFoundHelp') : t('reports.loadFailed') }}</p>
    <div class="mt-2 flex gap-2">
      <Button variant="outline" @click="router.push(orgPath(slug, '/reports'))"><Icon name="ArrowLeft" :size="14" />{{ t('reports.viewer.all') }}</Button>
      <Button v-if="failed === 0" @click="load()"><Icon name="RotateCw" :size="14" />{{ t('reports.retry') }}</Button>
    </div>
  </div>
  <div v-else-if="!run" class="page-detail grid gap-4" role="status" :aria-label="t('reports.run.loading')">
    <Skeleton class="h-6 w-64" /><Skeleton class="h-11 w-96" /><Skeleton class="h-48 w-full" />
  </div>
  <div v-else class="page-detail grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="report-run-page">
    <nav class="flex flex-wrap items-center gap-1 text-xs text-muted-foreground" :aria-label="t('modulePage.breadcrumb')">
      <BackButton :fallback="reportPath" :label="t('reports.title')" />
      <button type="button" class="hover:text-foreground" @click="router.push(orgPath(slug, '/reports'))">{{ t('reports.title') }}</button>
      <Icon name="ChevronRight" :size="12" />
      <button v-if="reportName" type="button" class="hover:text-foreground" @click="router.push(reportPath)">{{ reportName }}</button>
      <Icon v-if="reportName" name="ChevronRight" :size="12" />
      <span class="font-medium text-foreground" aria-current="page">{{ bulk ? bw('crumb') : t('reports.run.crumb') }}</span>
    </nav>
    <div class="flex flex-wrap items-start gap-3">
      <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon :name="bulk ? 'ListChecks' : formatIcon(run.format)" :size="20" /></span>
      <div class="min-w-0 flex-1">
        <h2 class="truncate text-xl font-semibold tracking-tight sm:text-2xl">{{ run.title }}</h2>
        <div class="mt-1 flex flex-wrap items-center gap-2"><span v-if="run.number" class="tnum font-mono text-xs text-muted-foreground" data-testid="run-number">{{ run.number }}</span><StatusPill :status="run.status" map="reportRun" data-testid="run-status" /><Badge v-if="!bulk" variant="outline">{{ t(`reports.export.${run.format}`) }}</Badge></div>
      </div>
      <div class="flex w-full gap-2 sm:w-auto">
        <Button v-if="cancelable" variant="outline" :disabled="busy" data-testid="run-cancel" @click="cancel"><Icon name="CircleX" :size="15" />{{ t('reports.run.cancel') }}</Button>
        <Button v-if="!working && EXPORTS.includes(run.type) && run.mine !== false" variant="outline" :disabled="busy" data-testid="run-again" @click="again"><Icon name="RotateCw" :size="15" />{{ t('reports.run.again') }}</Button>
      </div>
    </div>

    <Card class="grid gap-3 p-4 sm:p-5" data-testid="run-result">
      <template v-if="working">
        <div class="flex items-center gap-3"><Icon name="LoaderCircle" :size="20" class="animate-spin text-primary" /><p class="font-medium">{{ run.status === 'pending' ? t('reports.run.waiting') : bulk ? bw('working') : t('reports.run.making') }}</p></div>
        <div v-if="run.status === 'running' && run.progress !== null" class="grid gap-1" data-testid="run-progress">
          <div class="h-2 overflow-hidden rounded-full bg-muted" role="progressbar" :aria-valuenow="run.progress" aria-valuemin="0" aria-valuemax="100" :aria-label="t('reports.run.making')">
            <div class="h-full rounded-full bg-primary transition-[width] duration-500" :style="{ width: `${run.progress}%` }" />
          </div>
          <p class="tnum text-xs text-muted-foreground">{{ t('reports.run.progress', { n: run.progress }) }}</p>
        </div>
        <p class="text-sm text-muted-foreground">{{ t('reports.run.leave') }}</p>
      </template>
      <template v-else-if="run.status === 'completed' && run.result && bulk">
        <div class="flex flex-wrap gap-2" data-testid="run-bulk">
          <Badge variant="secondary"><Icon name="CircleCheck" :size="12" />{{ bw('done', { n: (run.result.done ?? 0).toLocaleString(intl()) }) }}</Badge>
          <template v-if="isImport && run.result.wrong !== undefined">
            <Badge v-if="run.result.updated" variant="secondary">{{ bw('updated', { n: run.result.updated.toLocaleString(intl()) }) }}</Badge>
            <Badge v-if="run.result.skipped_existing" variant="outline">{{ bw('skippedExisting', { n: run.result.skipped_existing.toLocaleString(intl()) }) }}</Badge>
            <Badge v-if="run.result.wrong" variant="warning">{{ bw('wrong', { n: run.result.wrong.toLocaleString(intl()) }) }}</Badge>
          </template>
          <Badge v-else-if="run.result.skipped_count" variant="warning">{{ bw('skipped', { n: (run.result.skipped_count ?? 0).toLocaleString(intl()) }) }}</Badge>
        </div>
        <template v-if="run.result.skipped?.length">
          <p class="text-sm">{{ bw('skippedList') }}</p>
          <ul class="max-h-96 divide-y overflow-y-auto rounded-lg border text-sm" data-testid="batch-skipped">
            <li v-for="x in run.result.skipped" :key="x.uuid" class="flex flex-wrap items-baseline justify-between gap-x-3 px-3 py-2"><span class="font-medium">{{ x.label }}</span><span class="text-muted-foreground">{{ x.reason }}</span></li>
          </ul>
          <p v-if="(run.result.skipped_count ?? 0) > run.result.skipped.length" class="text-xs text-muted-foreground">{{ bw('skippedMore', { n: (run.result.skipped_count ?? 0) - run.result.skipped.length }) }}</p>
        </template>
        <div v-if="isImport && run.result?.rows_file" class="flex flex-wrap items-center gap-3 rounded-lg border p-3" data-testid="run-import-rows">
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium">{{ run.result.rows_file.name }}</p>
            <p class="text-xs text-muted-foreground">{{ bw('rowsFileHelp') }}</p>
          </div>
          <Button :disabled="busy" variant="outline" data-testid="run-download-rows" @click="download"><Icon name="Download" :size="15" />{{ bw('downloadRows') }}</Button>
        </div>
      </template>
      <template v-else-if="run.status === 'completed' && run.result && run.result.file !== undefined">
        <div class="flex flex-wrap items-center gap-3">
          <div class="min-w-0 flex-1">
            <p class="truncate font-medium" data-testid="run-file">{{ run.result.file }}</p>
            <p class="tnum text-sm text-muted-foreground">{{ t('reports.run.rows', { n: run.result.rows.toLocaleString(intl()) }, run.result.rows) }} · {{ fileSize(run.result.size ?? 0, locale) }}</p>
            <p v-if="run.expires_at && left !== null" class="text-xs text-muted-foreground" data-testid="run-kept">{{ t('reports.run.kept', { date: date(run.expires_at), n: left }, left) }}</p>
          </div>
          <Button :disabled="busy" data-testid="run-download" @click="download"><Icon name="Download" :size="15" />{{ t('reports.run.download') }}</Button>
        </div>
        <div v-if="run.result.preview?.rows.length" class="grid gap-2" data-testid="run-preview">
          <h3 class="text-sm font-semibold">{{ t('reports.run.firstRows') }}</h3>
          <div class="overflow-x-auto rounded-md border">
            <table class="w-full text-left text-xs">
              <thead class="bg-muted/60"><tr><th v-for="(c, i) in run.result.preview.columns" :key="i" scope="col" class="whitespace-nowrap px-2.5 py-1.5 font-medium">{{ c }}</th></tr></thead>
              <tbody><tr v-for="(r, i) in run.result.preview.rows" :key="i" class="border-t"><td v-for="(v, j) in r" :key="j" class="whitespace-nowrap px-2.5 py-1.5">{{ v }}</td></tr></tbody>
            </table>
          </div>
        </div>
      </template>
      <template v-else-if="run.status === 'expired'">
        <div class="flex items-start gap-3" data-testid="run-expired"><Icon name="Clock" :size="20" class="text-muted-foreground" /><div><p class="font-medium">{{ t('reports.run.expiredTitle') }}</p><p class="text-sm text-muted-foreground">{{ run.expires_at ? `${t('reports.run.expiredOn', { date: date(run.expires_at) })}. ` : '' }}{{ t('reports.run.expiredHelp', { n: run.keep_days }, run.keep_days) }}</p></div></div>
      </template>
      <template v-else-if="run.status === 'failed'">
        <div class="flex items-start gap-3" data-testid="run-failed">
          <Icon name="TriangleAlert" :size="20" class="mt-0.5 shrink-0 text-destructive" />
          <div class="grid min-w-0 flex-1 gap-2">
            <div><p class="font-medium">{{ bulk ? bw('failedTitle') : t('reports.run.failedTitle') }}</p><p class="text-sm text-muted-foreground">{{ t('reports.run.failedHelp') }}</p></div>
            <ul v-if="problems.length" class="divide-y rounded-lg border text-sm" data-testid="run-problems">
              <li v-for="(p, i) in problems" :key="i" class="break-words px-3 py-2">{{ p }}</li>
            </ul>
            <ul v-if="isImport && run.result?.skipped?.length" class="max-h-96 divide-y overflow-y-auto rounded-lg border text-sm" data-testid="batch-skipped">
              <li v-for="x in run.result.skipped" :key="x.uuid" class="flex flex-wrap items-baseline justify-between gap-x-3 px-3 py-2"><span class="font-medium">{{ x.label }}</span><span class="text-muted-foreground">{{ x.reason }}</span></li>
            </ul>
            <div v-if="isImport && run.result?.rows_file" class="flex flex-wrap items-center gap-3 rounded-lg border p-3" data-testid="run-import-rows">
              <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium">{{ run.result.rows_file.name }}</p>
                <p class="text-xs text-muted-foreground">{{ bw('rowsFileHelp') }}</p>
              </div>
              <Button :disabled="busy" variant="outline" data-testid="run-download-rows" @click="download"><Icon name="Download" :size="15" />{{ bw('downloadRows') }}</Button>
            </div>
          </div>
        </div>
      </template>
      <template v-else>
        <p class="text-sm text-muted-foreground">{{ t('reports.run.canceledHelp') }}</p>
      </template>
    </Card>

    <Card class="p-4 sm:p-5">
      <h3 class="mb-3 text-sm font-semibold">{{ t('reports.run.whatWasAsked') }}</h3>
      <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_minmax(0,1fr)]" data-testid="run-asked">
        <template v-for="[k, v] in asked" :key="k"><dt class="text-muted-foreground">{{ k }}</dt><dd class="min-w-0 break-words">{{ v }}</dd></template>
      </dl>
    </Card>
  </div>
</template>
