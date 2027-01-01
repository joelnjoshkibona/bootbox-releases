<script setup lang="ts">
import { intl } from '@/app/i18n'
import { ListCard, useQuickFilter } from '@/components/app/list-card'
import { exportQuery } from '@/components/app/list-card/exportList'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { Select } from '@/components/ui/select'
import { defaultListFetcher, LIST_PARAMS, useListQuery } from '@/app/composables/useListQuery'
import { api, ApiError } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { orgPath } from '@/app/lib/menus'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { reportsClient } from '@/modules/reports/pages/client'
import ReportChart from '@/modules/reports/pages/ReportChart.vue'
import ReportChartSettings from '@/modules/reports/pages/ReportChartSettings.vue'
import ReportPanel, { type PanelPart } from '@/modules/reports/pages/ReportPanel.vue'
import ReportTableSettings from '@/modules/reports/pages/ReportTableSettings.vue'
import ReportViewsSettings, { type ViewMeta } from '@/modules/reports/pages/ReportViewsSettings.vue'
import { categoryLabel, changedFrom, chartSays, cleanState, columnWidth, defaultState, formatCell, groupKeyOf, isNumeric, openingView, orderedColumns, quickTabs, totalOf, type AggregateResult, type Aggregate, type ChartState, type ColumnState, type ExportFormat, type GroupRow, type GroupsResult, type QuickCounts, type ReportDefinition, type ReportField, type ReportView, type ViewState } from '@/modules/reports/pages/report'
import { NotSavedYet } from '@/app/lib/held'

/*
 * The report viewer: the report first. Its chart at the full width, then one ListCard over its rows by the list contract:
 * Filters · Sort (the report's own sorts) · Refresh, Export on the right (the table's files, then the chart's), the
 * report's quick tabs, its search, the chips, a summary row (rows, the grouping as a chip), then the table: a header row,
 * pinned columns and a totals row that stay put while it scrolls both ways. Everything that shapes the report is in one
 * panel behind "Chart and table": the chart, the table, the saved views. Save shows when anything a view keeps is no
 * longer as it was saved. Grouped, the table pages by group: each group row has its count and the server's subtotals
 * and folds. The aggregate strip, the subtotals and the chart are the server's, over every row the filters match. Exports
 * of the table are background runs. Everything here reads the definition; the viewer names no field of its own.
 */
type Row = Record<string, unknown>
const props = defineProps<{ def: ReportDefinition }>()
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()

/* ---- the view: what a saved view holds besides the list's own filters, search and sort */
const views = ref<ReportView[]>([...props.def.views])
const opening = openingView(views.value)
const current = ref<ReportView | null>(opening)
const start = opening ? cleanState(props.def, opening.state) : defaultState(props.def)
const columns = ref<ColumnState>({ cols: start.cols, pinned: start.pinned, aggs: start.aggs })
const group = ref(start.group)
const folded = ref(start.folded)
const showStrip = ref(start.strip)
const showFooter = ref(start.footer)
const chart = ref<ChartState | null>(start.chart)
const showChart = ref(start.show_chart)
const allRows = ref(start.all)

/* "All rows" asks for every row in one answer; above the limit the server refuses and the report offers its export. */
async function fetcher(endpoint: string, query: Record<string, unknown>, signal: AbortSignal) {
  if (!allRows.value) return defaultListFetcher<Row>(endpoint, query, signal)
  try {
    return await defaultListFetcher<Row>(endpoint, { ...query, params: { ...(query.params as object), paginate: false } }, signal)
  } catch (e) {
    if (!(e instanceof ApiError) || e.status !== 422) throw e
    const d = (e.data ?? {}) as { total?: number; limit?: number }
    toast(t('reports.viewer.tooMany'), { description: t('reports.viewer.tooManyBody', { total: (d.total ?? 0).toLocaleString(intl()), limit: (d.limit ?? props.def.all_rows_limit).toLocaleString(intl()) }), icon: 'TriangleAlert' })
    allRows.value = false
    return defaultListFetcher<Row>(endpoint, query, signal)
  }
}

const list = useListQuery<Row>(reportsClient.rowsPath(props.def.key), {
  noun: t('reports.viewer.rowsNoun'),
  sorts: props.def.sorts,
  defaultSort: props.def.sorts[0]?.value,
  defaultOrder: 'desc',
  perPage: 25,
  searchParam: 'q',
  fetcher,
})
watch(allRows, () => void list.load())

/* A view's filters and sort go into the address (one step); the search is the user's own and stays; an address that already carries a list view (a
 * shared link, Back) keeps it. */
const addressHasView = Object.keys(route.query).some((k) => LIST_PARAMS.test(k))
function applyListOf(s: ViewState) {
  void list.setView({ filters: s.filters, search: list.search.value, sort: s.sort, order: s.order })
}
if (opening && !addressHasView) applyListOf(start)

function applyView(v: ReportView | null) {
  const s = v ? cleanState(props.def, v.state) : defaultState(props.def)
  current.value = v
  columns.value = { cols: s.cols, pinned: s.pinned, aggs: s.aggs }
  group.value = s.group
  folded.value = s.folded
  showStrip.value = s.strip
  showFooter.value = s.footer
  chart.value = s.chart
  showChart.value = s.show_chart
  allRows.value = s.all
  groupPage.value = 1
  applyListOf(s)
}

/** The view as it is now, as a saved view holds it. */
const state = computed<ViewState>(() => ({
  ...columns.value,
  group: group.value,
  folded: folded.value,
  strip: showStrip.value,
  footer: showFooter.value,
  all: allRows.value,
  filters: { ...list.filters.value },
  sort: list.sort.value,
  order: list.order.value,
  chart: chart.value,
  show_chart: showChart.value,
}))
const changed = computed(() => changedFrom(state.value, current.value?.state ?? null, props.def))

/* ---- saved views */
/* The select cannot hold an empty value: the report as it comes is 'report' here. */
const REPORT_DEFAULT = 'report'
const viewOptions = computed(() => [
  { value: REPORT_DEFAULT, label: t('reports.views.reportDefault') },
  ...views.value.map((v) => ({ value: v.uuid, label: v.mine ? (v.shared ? t('reports.views.mineShared', { name: v.name }) : t('reports.views.mine', { name: v.name })) : t('reports.views.sharedBy', { name: v.name, owner: v.owner ?? '' }) })),
])
const pickView = (uuid: string | number) => applyView(views.value.find((v) => v.uuid === uuid) ?? null)
const saving = ref(false)
/** Saves the screen as a view (new, or onto one of the user's own); `keepState` changes only its name, sharing or default. Answers '' or why not. */
async function save(meta: ViewMeta, onto: ReportView | null, keepState = false): Promise<string> {
  saving.value = true
  try {
    const saved = await reportsClient.saveView(props.def.key, { ...meta, state: keepState && onto ? cleanState(props.def, onto.state) : state.value }, onto?.uuid)
    views.value = [...views.value.filter((v) => v.uuid !== saved.uuid).map((v) => (saved.is_default && v.mine ? { ...v, is_default: false } : v)), saved].sort((a, b) => Number(b.is_default) - Number(a.is_default) || a.name.localeCompare(b.name))
    if (!keepState || current.value?.uuid === saved.uuid) current.value = saved
    toast(t('reports.views.saved'), saved.shared ? t('reports.views.savedShared', { name: saved.name }) : saved.name, 'Bookmark')
    return ''
  } catch (e) {
    const why = e instanceof ApiError ? (e.errors.name?.[0] ?? e.message) : t('reports.views.saveFailed')
    toast(t('reports.views.saveFailed'), { description: why, icon: 'TriangleAlert', tone: 'danger' })
    return why
  } finally {
    saving.value = false
  }
}
async function removeView(v: ReportView) {
  try {
    await reportsClient.deleteView(props.def.key, v.uuid)
    views.value = views.value.filter((x) => x.uuid !== v.uuid)
    if (current.value?.uuid === v.uuid) applyView(null)
    toast(t('reports.views.deleted'), v.name, 'Trash2')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('reports.views.deleteFailed'), { description: v.name, icon: 'TriangleAlert', tone: 'danger' })
  }
}

/* ---- the panel: beside the report when there is room, else from the bottom with what it changes moved above it */
const WIDE = '(min-width: 1024px)'
const wide = ref(typeof window !== 'undefined' && !!window.matchMedia?.(WIDE).matches)
let mq: MediaQueryList | null = null
const onWide = () => (wide.value = !!mq?.matches)
onMounted(() => {
  mq = window.matchMedia?.(WIDE) ?? null
  mq?.addEventListener('change', onWide)
})
const panel = ref(false)
const parts = computed<PanelPart[]>(() => (chart.value ? ['chart', 'table', 'views'] : ['table', 'views']))
const part = ref<PanelPart>(start.chart ? 'chart' : 'table')
const panelButton = ref<HTMLElement | null>(null)
const chartCard = ref<HTMLElement | null>(null)
const tableBox = ref<HTMLElement | null>(null)
const drawn = ref<InstanceType<typeof ReportChart> | null>(null)
function openPanel(p: PanelPart) {
  part.value = p
  panel.value = true
}
function closePanel() {
  panel.value = false
  void nextTick(() => panelButton.value?.querySelector('button')?.focus({ preventScroll: true }))
}
watch([panel, part, showChart, wide], () => void nextTick(() => {
  drawn.value?.reflow()
  if (!panel.value || wide.value || part.value === 'views') return
  const el = part.value === 'chart' ? chartCard.value : tableBox.value
  if (el?.offsetParent) el.scrollIntoView({ block: 'start' })
}))
const says = computed(() => (chart.value ? chartSays(props.def, chart.value, (k, named) => t(k, named ?? {})) : ''))

/* the report's quick tabs, or none. */
const quick = props.def.quick ? useQuickFilter(list, props.def.quick.key) : null
const quickValue = computed(() => quick?.value)
const setQuick = (v: string) => {
  if (quick) quick.value = v
}
const counts = shallowRef<QuickCounts | null>(null)
const tabs = computed(() => quickTabs(props.def, counts.value, t('reports.viewer.allTab')))

/* The view's query (filters, search, sort) for the strip, tabs, groups, chart and exports. */
const viewQuery = computed(() => exportQuery(list))
const activeAggs = computed(() => Object.fromEntries(Object.entries(columns.value.aggs).map(([k, a]) => [k, a])))

/* The aggregate strip (every matching row) and the quick tabs' counts follow each load of the rows. A grouped table's
 * totals row is the strip's figures too (every row of every group). */
const strip = shallowRef<AggregateResult | null>(null)
let figures: AbortController | null = null
async function loadFigures() {
  figures?.abort()
  const c = (figures = new AbortController())
  try {
    const [nextCounts, nextStrip] = await Promise.all([
      props.def.quick ? reportsClient.counts(props.def.key, viewQuery.value, c.signal) : Promise.resolve(null),
      showStrip.value || group.value ? reportsClient.aggregate(props.def.key, { ...viewQuery.value, aggs: activeAggs.value }, c.signal) : Promise.resolve(null),
    ])
    if (c.signal.aborted) return
    counts.value = nextCounts
    strip.value = nextStrip
  } catch {
    /* the figures keep their last values; the rows report their own failure */
  }
}
watch(() => [list.updatedAt.value, showStrip.value, group.value, JSON.stringify(activeAggs.value)], () => void loadFigures(), { immediate: true })

/* ---- Group: the groups of the view, paged, each with its count and subtotals; a group's rows when it is open */
const groupField = computed(() => props.def.fields.find((f) => f.key === group.value))
const groupsData = shallowRef<GroupsResult | null>(null)
const groupPage = ref(1)
const groupsLoading = ref(false)
const open = ref<Record<string, boolean>>({})
const groupRows = ref<Record<string, Row[] | 'loading' | 'failed'>>({})
const groupCounts = shallowRef<Record<string, number> | null>(null)
let groupCtrl: AbortController | null = null

async function rowsOf(values: string[], signal?: AbortSignal): Promise<Row[]> {
  const q = viewQuery.value
  const res = await api(reportsClient.rowsPath(props.def.key), { query: { filters: q.filters, params: { ...(q.params as object), paginate: false }, group: group.value, group_values: values }, signal })
  return payload<{ data: Row[] }>(res).data
}

async function loadGroups() {
  groupCtrl?.abort()
  if (!group.value) {
    groupsData.value = null
    return
  }
  const c = (groupCtrl = new AbortController())
  groupsLoading.value = true
  try {
    const g = await reportsClient.groups(props.def.key, { ...viewQuery.value, group: group.value, aggs: activeAggs.value, params: { ...(viewQuery.value.params as object), page: groupPage.value, per_page: 25 } }, c.signal)
    if (c.signal.aborted) return
    groupsData.value = g
    groupRows.value = {}
    open.value = Object.fromEntries(g.data.map((x) => [x.value, !folded.value]))
    if (!folded.value && g.data.length) {
      const values = g.data.map((x) => x.value)
      values.forEach((v) => (groupRows.value[v] = 'loading'))
      try {
        const rows = await rowsOf(values, c.signal)
        if (c.signal.aborted) return
        const by: Record<string, Row[]> = Object.fromEntries(values.map((v) => [v, []]))
        for (const r of rows) by[groupKeyOf(groupField.value!, r[group.value])]?.push(r)
        groupRows.value = by
      } catch (e) {
        if (c.signal.aborted) return
        // Too many rows to open every group at once: start folded and say so.
        open.value = Object.fromEntries(values.map((v) => [v, false]))
        groupRows.value = {}
        if (e instanceof ApiError && e.status === 422) toast(t('reports.group.tooMany'), { description: t('reports.group.tooManyBody'), icon: 'Layers' })
      }
    }
  } catch {
    if (!c.signal.aborted) groupsData.value = null
  } finally {
    if (groupCtrl === c) groupsLoading.value = false
  }
}
watch(() => [list.updatedAt.value, group.value, folded.value, groupPage.value, JSON.stringify(activeAggs.value)], () => void loadGroups(), { immediate: true })
watch(() => [group.value, JSON.stringify(list.filters.value), list.search.value], () => (groupPage.value = 1))

async function toggleGroup(g: GroupRow) {
  const v = g.value
  open.value = { ...open.value, [v]: !open.value[v] }
  if (!open.value[v] || Array.isArray(groupRows.value[v])) return
  groupRows.value = { ...groupRows.value, [v]: 'loading' }
  try {
    const rows = await rowsOf([v])
    groupRows.value = { ...groupRows.value, [v]: rows }
  } catch (e) {
    groupRows.value = { ...groupRows.value, [v]: 'failed' }
    if (e instanceof ApiError && e.status === 422) toast(t('reports.group.tooMany'), { description: t('reports.group.tooManyOne'), icon: 'Layers' })
  }
}

/* How many groups each field makes, for the Table part; asked again when the view's rows change while it is open. */
const tableOpen = computed(() => panel.value && part.value === 'table')
watch(() => [tableOpen.value, list.updatedAt.value], async () => {
  if (!tableOpen.value) return
  try {
    groupCounts.value = await reportsClient.groupCounts(props.def.key, viewQuery.value)
  } catch {
    groupCounts.value = null
  }
})

/* ---- the table */
const ordered = computed(() => orderedColumns(props.def, columns.value))
const tableWidth = computed(() => ordered.value.reduce((w, c) => w + columnWidth(c.field), 0))
const aggOf = (key: string): Aggregate | null => (columns.value.aggs[key] || null) as Aggregate | null
const stripFields = computed(() => props.def.fields.filter((f) => isNumeric(f) && strip.value?.totals[f.key]))
const total = computed(() => list.meta.value.total ?? list.rows.value.length)
const fmt = (key: string, v: unknown) => {
  const f = props.def.fields.find((x) => x.key === key)
  return f ? formatCell(f, v, locale.value) : String(v ?? '')
}
const footerCell = (key: string) => {
  const agg = aggOf(key)
  if (!agg) return ''
  if (group.value) return strip.value?.totals[key] ? fmt(key, strip.value.totals[key].value) : ''
  return fmt(key, totalOf(list.rows.value, key, agg))
}
const subtotal = (g: GroupRow, key: string) => (aggOf(key) && g.totals[key] ? fmt(key, g.totals[key].value) : '')
const groupLabel = (g: GroupRow) => categoryLabel(groupField.value, g.value, 'day', t('reports.chart.none'), locale.value)
const cellClass = (c: { field: ReportField; left: number | null }) => [c.left !== null && 'sticky z-10', isNumeric(c.field) && 'tnum text-right']
const hasRows = computed(() => (group.value ? (groupsData.value?.data.length ?? 0) > 0 : list.rows.value.length > 0))

/* ---- exports: the server makes the file over every matching row, as a background run */
const exportItems = computed<MenuItem[]>(() => [
  { id: 'xlsx', label: t('reports.export.xlsx'), icon: 'Sheet' },
  { id: 'csv', label: t('reports.export.csv'), icon: 'FileText' },
  { id: 'pdf', label: t('reports.export.pdf'), icon: 'FileDown', disabled: total.value > props.def.pdf_rows_limit },
  ...(chart.value && showChart.value && drawn.value?.ready
    ? [{ separator: true }, { id: 'chart-png', label: t('reports.chart.png'), icon: 'Image' }, { id: 'chart-svg', label: t('reports.chart.svg'), icon: 'PenTool' }, { id: 'chart-pdf', label: t('reports.chart.pdf'), icon: 'FileDown' }, { id: 'chart-csv', label: t('reports.chart.csv'), icon: 'FileText' }]
    : []),
])
const onExport = (it: MenuItem) => (String(it.id).startsWith('chart-') ? drawn.value?.download(String(it.id).slice(6)) : void exportView(it))
const exporting = ref(false)
async function exportView(it: MenuItem) {
  exporting.value = true
  try {
    const run = await reportsClient.run(props.def.key, {
      ...viewQuery.value,
      format: it.id as ExportFormat,
      view: current.value?.name ?? null,
      cols: ordered.value.map((c) => c.field.key),
      aggs: columns.value.aggs,
      group: group.value,
    })
    const slug = String(route.params.org)
    toast(t('reports.export.started'), {
      description: t('reports.export.startedBody'),
      icon: 'Clock',
      duration: 8000,
      actions: [{ label: t('reports.export.open'), onClick: () => void router.push(orgPath(slug, `/reports/runs/${run.uuid}`)) }],
    })
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('reports.export.failed'), { description: e instanceof ApiError ? e.message : '', icon: 'TriangleAlert', tone: 'danger' })
  } finally {
    exporting.value = false
  }
}

onBeforeUnmount(() => {
  figures?.abort()
  groupCtrl?.abort()
  mq?.removeEventListener('change', onWide)
})
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex flex-wrap items-center gap-3">
      <div class="min-w-0 flex-1 basis-64"><slot name="heading" /></div>
      <div class="flex w-full items-center gap-2 sm:w-auto" data-testid="report-views">
        <Select class="min-w-0 flex-1 sm:w-64 sm:flex-none" :model-value="current?.uuid ?? REPORT_DEFAULT" :options="viewOptions" :aria-label="t('reports.views.pick')" @update:model-value="pickView" />
        <Button v-if="changed" variant="outline" data-testid="view-changed" @click="openPanel('views')"><Icon name="Bookmark" :size="15" />{{ t('reports.views.update') }}</Button>
        <span ref="panelButton" class="inline-flex"><Button :variant="panel ? 'secondary' : 'outline'" class="max-lg:px-2.5" :aria-expanded="panel" aria-controls="report-panel" :aria-label="t('reports.panel.title')" data-testid="report-panel-open" @click="panel = !panel"><Icon name="Settings" :size="16" /><span class="hidden lg:inline">{{ t('reports.panel.title') }}</span></Button></span>
      </div>
    </div>

    <div :class="['grid grid-cols-[minmax(0,1fr)] items-start gap-4', panel && 'lg:grid-cols-[minmax(0,1fr)_340px]']">
      <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4" :style="panel && !wide ? { paddingBottom: '56dvh' } : undefined">
        <div v-if="chart && showChart" ref="chartCard" class="scroll-mt-16" data-testid="report-chart">
          <Card class="min-w-0">
            <div class="grid grid-cols-[minmax(0,1fr)] gap-1 px-3 pb-3 pt-2 sm:px-4">
              <button type="button" class="-ml-2 inline-flex min-h-9 max-w-full items-center gap-1.5 justify-self-start rounded-md px-2 text-left text-sm font-semibold hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" data-testid="chart-says" :aria-label="t('reports.chart.says.change', { says })" @click="openPanel('chart')"><span class="min-w-0">{{ says }}</span><Icon name="ChevronDown" :size="14" class="shrink-0 text-muted-foreground" /></button>
              <ReportChart ref="drawn" :def="def" :settings="chart" :query="viewQuery" :reload="list.updatedAt.value" />
            </div>
          </Card>
        </div>

        <p v-if="list.error.value && !list.rows.value.length" class="grid h-32 place-items-center rounded-xl border border-dashed text-sm text-muted-foreground" role="alert">{{ t('reports.viewer.loadFailed') }}</p>
        <ListCard v-else :list="list" :tabs="tabs" :quick="quickValue" :search="list.search.value" :placeholder="t('reports.viewer.searchPlaceholder')" :footer="!group" @update:quick="setQuick" @update:search="(v) => list.setSearch(v)">
          <template #actions>
            <DropdownMenu :items="exportItems" @select="onExport">
              <template #trigger><Button size="sm" :disabled="exporting" data-testid="export-menu"><Icon :name="exporting ? 'LoaderCircle' : 'FileDown'" :size="15" :class="exporting && 'animate-spin'" /><span class="hidden sm:inline">{{ t('reports.viewer.export') }}</span></Button></template>
            </DropdownMenu>
          </template>
          <template #summary>
            <div class="grid gap-3 px-3 py-2.5 sm:px-4">
              <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                <span class="tnum text-muted-foreground" data-testid="report-count">{{ group && groupsData ? t('reports.group.summary', { groups: groupsData.meta.total.toLocaleString(intl()), rows: total.toLocaleString(intl()) }) : t('reports.viewer.rowsOf', { shown: list.rows.value.length.toLocaleString(intl()), total: total.toLocaleString(intl()) }) }}</span>
                <span v-if="group" class="inline-flex max-w-full items-center gap-1 rounded-full border bg-background px-1 py-0.5 text-xs" data-testid="group-chip">
                  <button type="button" class="inline-flex min-w-0 items-center gap-1 rounded-full px-1.5 hover:underline" @click="openPanel('table')"><Icon name="Layers" :size="12" class="shrink-0" /><span class="min-w-0 break-words">{{ t('reports.group.chip', { field: (groupField?.label ?? '').toLowerCase() }) }}</span></button>
                  <button type="button" class="grid h-5 w-5 place-items-center rounded-full text-muted-foreground hover:bg-accent hover:text-foreground" :aria-label="t('reports.group.remove')" @click="group = ''"><Icon name="X" :size="12" /></button>
                </span>
              </div>
              <div v-if="showStrip && strip" class="grid grid-cols-2 gap-2 sm:grid-cols-4" :aria-label="t('reports.viewer.stripAria')" data-testid="agg-strip">
                <div class="rounded-lg border bg-background p-2.5"><p class="text-xs text-muted-foreground">{{ t('reports.viewer.rowsMatching') }}</p><p class="tnum text-lg font-semibold">{{ strip.rows.toLocaleString(intl()) }}</p></div>
                <div v-for="f in stripFields" :key="f.key" class="rounded-lg border bg-background p-2.5">
                  <p class="truncate text-xs text-muted-foreground">{{ t('reports.viewer.aggOf', { agg: t(`reports.agg.${strip.totals[f.key].agg}`), field: f.label.toLowerCase() }) }}</p>
                  <p class="tnum truncate text-lg font-semibold">{{ fmt(f.key, strip.totals[f.key].value) }}</p>
                </div>
              </div>
            </div>
          </template>
          <div ref="tableBox" class="max-h-[560px] scroll-mt-16 overflow-auto" data-testid="report-scroll" tabindex="0" :aria-label="t('reports.viewer.tableAria')">
            <table class="border-separate border-spacing-0 text-sm" :style="{ width: `${tableWidth}px`, minWidth: '100%' }">
              <thead>
                <tr>
                  <th v-for="c in ordered" :key="c.field.key" scope="col" :style="{ width: `${columnWidth(c.field)}px`, minWidth: `${columnWidth(c.field)}px`, left: c.left === null ? undefined : `${c.left}px` }" :class="['sticky top-0 border-b bg-muted px-3 py-2 text-left text-xs font-medium text-muted-foreground', c.left === null ? 'z-20' : 'z-30', isNumeric(c.field) && 'text-right']">
                    <span class="inline-flex items-center gap-1"><Icon v-if="c.left !== null" name="Pin" :size="11" :aria-label="t('reports.viewer.pinned')" />{{ c.field.label }}</span>
                  </th>
                </tr>
              </thead>
              <tbody v-if="group">
                <template v-for="g in groupsData?.data ?? []" :key="g.value">
                  <tr class="cursor-pointer" data-testid="report-group" :aria-expanded="!!open[g.value]" @click="toggleGroup(g)">
                    <td v-for="(c, i) in ordered" :key="c.field.key" :style="{ left: c.left === null ? undefined : `${c.left}px` }" :class="['border-b bg-accent px-3 py-2 font-medium', ...cellClass(c)]">
                      <span v-if="i === 0" class="inline-flex items-center gap-1.5 whitespace-nowrap"><Icon :name="open[g.value] ? 'ChevronDown' : 'ChevronRight'" :size="14" />{{ groupLabel(g) }} <span class="text-xs font-normal text-muted-foreground tnum">· {{ g.rows.toLocaleString(intl()) }}</span></span>
                      <template v-else>{{ subtotal(g, c.field.key) }}</template>
                    </td>
                  </tr>
                  <template v-if="open[g.value]">
                    <tr v-if="groupRows[g.value] === 'loading' || groupRows[g.value] === undefined"><td :colspan="ordered.length" class="border-b bg-card px-3 py-2 text-xs text-muted-foreground">{{ t('reports.group.loading') }}</td></tr>
                    <tr v-else-if="groupRows[g.value] === 'failed'"><td :colspan="ordered.length" class="border-b bg-card px-3 py-2 text-xs text-muted-foreground">{{ t('reports.group.rowsFailed') }}</td></tr>
                    <template v-else>
                      <tr v-for="(r, j) in groupRows[g.value] as Row[]" :key="String(r.id ?? j)" class="hover:[&>td]:bg-accent/50">
                        <td v-for="c in ordered" :key="c.field.key" :style="{ left: c.left === null ? undefined : `${c.left}px` }" :class="['border-b bg-card px-3 py-1.5', ...cellClass(c)]">{{ fmt(c.field.key, r[c.field.key]) }}</td>
                      </tr>
                    </template>
                  </template>
                </template>
                <tr v-if="groupsData && !groupsData.data.length && !groupsLoading"><td :colspan="ordered.length" class="px-3 py-10 text-center text-muted-foreground">{{ t('reports.viewer.empty') }}</td></tr>
              </tbody>
              <tbody v-else>
                <tr v-for="(r, i) in list.rows.value" :key="String(r.id ?? i)" class="hover:[&>td]:bg-accent/50">
                  <td v-for="c in ordered" :key="c.field.key" :style="{ left: c.left === null ? undefined : `${c.left}px` }" :class="['border-b bg-card px-3 py-1.5', ...cellClass(c)]">{{ fmt(c.field.key, r[c.field.key]) }}</td>
                </tr>
                <tr v-if="!list.rows.value.length && !list.loading.value"><td :colspan="ordered.length" class="px-3 py-10 text-center text-muted-foreground">{{ t('reports.viewer.empty') }}</td></tr>
              </tbody>
              <tfoot v-if="showFooter && hasRows">
                <tr>
                  <td v-for="(c, i) in ordered" :key="c.field.key" :style="{ left: c.left === null ? undefined : `${c.left}px` }" :class="['sticky bottom-0 border-t-2 bg-muted px-3 py-2 font-semibold', c.left === null ? 'z-20' : 'z-30', isNumeric(c.field) && 'tnum text-right']" data-testid="report-total">
                    <span v-if="i === 0 && !isNumeric(c.field)" class="text-xs font-medium text-muted-foreground">{{ group ? t('reports.group.allGroups') : allRows ? t('reports.viewer.allRowsTotal') : t('reports.viewer.thisPage') }}</span>
                    <template v-else>{{ footerCell(c.field.key) }}</template>
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
          <div v-if="group && groupsData && groupsData.meta.last_page > 1" class="flex items-center justify-between gap-2 border-t px-3 py-2 text-sm" data-testid="group-pager">
            <span class="tnum text-muted-foreground">{{ t('reports.group.page', { page: groupsData.meta.page, pages: groupsData.meta.last_page, n: groupsData.meta.total.toLocaleString(intl()) }) }}</span>
            <span class="flex gap-1">
              <Button variant="outline" size="sm" :disabled="groupPage <= 1" :aria-label="t('reports.group.prev')" @click="groupPage--"><Icon name="ChevronLeft" :size="15" /></Button>
              <Button variant="outline" size="sm" :disabled="groupPage >= groupsData.meta.last_page" :aria-label="t('reports.group.next')" @click="groupPage++"><Icon name="ChevronRight" :size="15" /></Button>
            </span>
          </div>
        </ListCard>
      </div>
      <ReportPanel v-if="panel" v-model:part="part" :parts="parts" :wide="wide" @close="closePanel">
        <ReportChartSettings v-if="part === 'chart' && chart" v-model="chart" v-model:shown="showChart" :def="def" />
        <ReportTableSettings v-else-if="part === 'table'" v-model:columns="columns" v-model:group="group" v-model:folded="folded" v-model:strip="showStrip" v-model:footer="showFooter" v-model:all="allRows" :def="def" :counts="groupCounts" />
        <ReportViewsSettings v-else :views="views" :current="current" :changed="changed" :saving="saving" :save="save" @pick="applyView" @undo="applyView(current)" @remove="removeView" />
      </ReportPanel>
    </div>
  </div>
</template>
