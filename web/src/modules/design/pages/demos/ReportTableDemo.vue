<script setup lang="ts">
import { ListCard } from '@/components/app/list-card'
import { useClientList } from '@/components/app/list-toolbar'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { reportsClient } from '@/modules/reports/pages/client'
import ReportChart from '@/modules/reports/pages/ReportChart.vue'
import ReportChartSettings from '@/modules/reports/pages/ReportChartSettings.vue'
import ReportPanel, { type PanelPart } from '@/modules/reports/pages/ReportPanel.vue'
import ReportTableSettings from '@/modules/reports/pages/ReportTableSettings.vue'
import { categoryLabel, columnWidth, defaultChart, defaultColumns, formatCell, groupFields, groupKeyOf, isNumeric, orderedColumns, totalOf, type Aggregate, type Bucket, type ChartResult, type ChartState, type ColumnState, type ReportDefinition, type ReportField } from '@/modules/reports/pages/report'

/*
 * A report over sample approval requests: the real chart (Highcharts) and the real panel that shapes it and the table, over a table drawn with the viewer's own helpers (pinned columns, totals row, groups with subtotals that fold). What is faked: the
 * rows are useClientList's (the viewer reads GET /reports/view/{key}/rows through useListQuery, which has no seam), the
 * table is a short copy of ReportViewer's, and reportsClient.chart and .aggregate are swapped for in-memory answers
 * while the demo is open (put back when it closes). Left out: saved views, quick tabs, the totals of every row, paging and
 * All rows, and exports (background runs).
 */
type Row = Record<string, string | number>
const f = (key: string, label: string, type: ReportField['type'], group: boolean, agg: Aggregate | null = null): ReportField => ({ key, label, type, group, agg })
const def: ReportDefinition = {
  key: 'design-requests',
  name: 'Requests by branch',
  description: 'Approval requests per branch and user, with the amounts they ask for.',
  module: 'Design',
  fields: [f('branch', 'Branch', 'text', true), f('day', 'Day', 'date', true), f('user', 'Raised by', 'text', true), f('kind', 'Kind', 'text', true), f('requests', 'Requests', 'number', false, 'sum'), f('amount', 'Amount', 'money', false, 'sum'), f('average', 'Average amount', 'money', false, 'avg')],
  quick: null,
  sorts: [{ value: 'day', label: 'Day' }, { value: 'amount', label: 'Amount' }],
  all_rows_limit: 5000,
  pdf_rows_limit: 2000,
  views: [],
}
const BRANCHES = ['Arusha Branch', 'Moshi Branch', 'Mwanza Branch', 'Kariakoo Branch']
const USERS = ['Amina Juma', 'Omari Mwinyi', 'Rehema Mrema']
const KINDS = ['Claim', 'Budget change', 'Transfer']
const ROWS: Row[] = Array.from({ length: 24 }, (_, i) => {
  const requests = 18 + ((i * 37) % 41)
  const amount = requests * (14500 + ((i * 2731) % 9000))
  return { id: i + 1, branch: BRANCHES[i % 4], day: `2026-${String(9 + (i % 3)).padStart(2, '0')}-${String(3 + ((i * 7) % 25)).padStart(2, '0')}`, user: USERS[i % 3], kind: KINDS[(i * 5) % 3], requests, amount, average: Math.round(amount / requests) }
})

const search = ref('')
const list = useClientList<Row>({
  noun: 'rows',
  rows: ROWS,
  query: search,
  search: (r, s) => `${r.branch} ${r.user}`.toLowerCase().includes(s),
  sorts: [{ value: 'day', label: 'Day', get: (r) => r.day }, { value: 'amount', label: 'Amount', get: (r) => r.amount }],
  fields: [
    { key: 'branch', label: 'Branch', type: 'select', options: BRANCHES.map((v) => ({ value: v, label: v })), get: (r) => r.branch },
    { key: 'user', label: 'Raised by', type: 'select', options: USERS.map((v) => ({ value: v, label: v })), get: (r) => r.user },
    { key: 'amount', label: 'Amount', type: 'number', get: (r) => r.amount },
  ],
  order: 'desc',
})
const rows = list.rows

/* ---- the stubbed client: the chart's figures and the one number, from the rows the filters leave */
const field = (key: string) => def.fields.find((x) => x.key === key)
const weekOf = (d: string) => {
  const x = new Date(`${d}T00:00:00`)
  x.setDate(x.getDate() - ((x.getDay() + 6) % 7))
  return `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`
}
const bucketOf = (d: string, b: Bucket) => (b === 'month' ? d.slice(0, 7) : b === 'week' ? weekOf(d) : d)
function chartOf(ch: ChartState): ChartResult {
  const date = field(ch.x)?.type === 'date'
  const catOf = (r: Row) => (date ? bucketOf(String(r[ch.x]), ch.bucket) : String(r[ch.x] ?? ''))
  const at = (c: string, more: (r: Row) => boolean = () => true) => rows.value.filter((r) => catOf(r) === c && more(r))
  const y0 = ch.ys[0]
  let cats = [...new Set(rows.value.map(catOf))]
  cats = date ? cats.sort() : cats.sort((a, b) => totalOf(at(b), y0.key, y0.agg) - totalOf(at(a), y0.key, y0.agg))
  const truncated = !date && ch.top > 0 && cats.length > ch.top
  if (truncated) cats = cats.slice(0, ch.top)
  const series = ch.series
    ? [...new Set(rows.value.map((r) => String(r[ch.series])))].sort().map((v) => ({ key: y0.key, agg: y0.agg, name: v, data: cats.map((c) => totalOf(at(c, (r) => String(r[ch.series]) === v), y0.key, y0.agg)) }))
    : ch.ys.map((y) => ({ key: y.key, agg: y.agg, name: null, data: cats.map((c) => totalOf(at(c), y.key, y.agg)) }))
  return { categories: cats, series, truncated }
}
const original = { chart: reportsClient.chart, aggregate: reportsClient.aggregate }
const later = <T,>(v: T) => new Promise<T>((r) => setTimeout(() => r(v), 200))
reportsClient.chart = (_key, _query, ch) => later(chartOf(ch))
reportsClient.aggregate = (_key, query) => {
  const aggs = (query.aggs ?? {}) as Record<string, Aggregate>
  return later({ rows: rows.value.length, totals: Object.fromEntries(Object.entries(aggs).map(([k, a]) => [k, { agg: a, value: totalOf(rows.value, k, a) }])) })
}
onBeforeUnmount(() => Object.assign(reportsClient, original))

const chart = ref<ChartState>({ ...defaultChart(def)!, x: 'branch', ys: [{ key: 'amount', agg: 'sum' }], series: 'kind' })
const showChart = ref(true)
const part = ref<PanelPart>('chart')
const query = computed(() => ({ filters: list.filters.value, search: search.value }))

/* ---- columns, totals and groups, as the viewer keeps them */
const columns = ref<ColumnState>({ ...defaultColumns(def), pinned: ['branch', 'day'] })
const footer = ref(true)
const group = ref('')
const folded = ref(false)
const open = ref<Record<string, boolean>>({})
const ordered = computed(() => orderedColumns(def, columns.value))
const tableWidth = computed(() => ordered.value.reduce((w, c) => w + columnWidth(c.field), 0))
const aggOf = (key: string) => (columns.value.aggs[key] || null) as Aggregate | null
const fmt = (key: string, v: unknown) => formatCell(field(key)!, v)
const groupField = computed(() => field(group.value))
const groups = computed(() => {
  const gf = groupField.value
  if (!gf) return []
  const by = new Map<string, Row[]>()
  for (const r of rows.value) by.set(groupKeyOf(gf, r[gf.key]), [...(by.get(groupKeyOf(gf, r[gf.key])) ?? []), r])
  return [...by.entries()].sort(([a], [b]) => a.localeCompare(b)).map(([value, rs]) => ({ value, rows: rs, label: categoryLabel(gf, value, 'day', '(none)') }))
})
const groupCounts = computed(() => Object.fromEntries(groupFields(def).map((g) => [g.key, new Set(rows.value.map((r) => groupKeyOf(g, r[g.key]))).size])))
const total = (rs: Row[], key: string) => (aggOf(key) ? fmt(key, totalOf(rs, key, aggOf(key)!)) : '')
watch([group, folded], () => (open.value = {}))
const isOpen = (v: string) => open.value[v] ?? !folded.value
const cellClass = (c: { field: ReportField; left: number | null }) => [c.left !== null && 'sticky z-10', isNumeric(c.field) && 'tnum text-right']
const at = (c: { left: number | null }) => ({ left: c.left === null ? undefined : `${c.left}px` })
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4">
      <Card v-if="showChart" class="min-w-0 p-3"><ReportChart :def="def" :settings="chart" :query="query" :reload="list.updatedAt.value" /></Card>
      <ListCard v-model:search="search" :list="list" :footer="false" placeholder="Search branch or user">
        <template #summary><p class="tnum px-4 py-2.5 text-sm text-muted-foreground">{{ group ? `${groups.length} groups · ${rows.length} rows` : `${rows.length} of ${ROWS.length} rows` }}</p></template>
        <div class="max-h-[420px] overflow-auto" tabindex="0" aria-label="Requests by branch">
          <table class="border-separate border-spacing-0 text-sm" :style="{ width: `${tableWidth}px`, minWidth: '100%' }">
            <thead>
              <tr>
                <th v-for="c in ordered" :key="c.field.key" scope="col" :style="{ width: `${columnWidth(c.field)}px`, minWidth: `${columnWidth(c.field)}px`, ...at(c) }" :class="['sticky top-0 border-b bg-muted px-3 py-2 text-left text-xs font-medium text-muted-foreground', c.left === null ? 'z-20' : 'z-30', isNumeric(c.field) && 'text-right']">
                  <span class="inline-flex items-center gap-1"><Icon v-if="c.left !== null" name="Pin" :size="11" aria-label="Pinned" />{{ c.field.label }}</span>
                </th>
              </tr>
            </thead>
            <tbody v-if="group">
              <template v-for="g in groups" :key="g.value">
                <tr class="cursor-pointer" :aria-expanded="isOpen(g.value)" @click="open = { ...open, [g.value]: !isOpen(g.value) }">
                  <td v-for="(c, i) in ordered" :key="c.field.key" :style="at(c)" :class="['border-b bg-accent px-3 py-2 font-medium', ...cellClass(c)]">
                    <span v-if="i === 0" class="inline-flex items-center gap-1.5 whitespace-nowrap"><Icon :name="isOpen(g.value) ? 'ChevronDown' : 'ChevronRight'" :size="14" />{{ g.label }} <span class="tnum text-xs font-normal text-muted-foreground">· {{ g.rows.length }}</span></span>
                    <template v-else-if="isNumeric(c.field)">{{ total(g.rows, c.field.key) }}</template>
                  </td>
                </tr>
                <template v-if="isOpen(g.value)">
                  <tr v-for="r in g.rows" :key="r.id" class="hover:[&>td]:bg-accent/50">
                    <td v-for="c in ordered" :key="c.field.key" :style="at(c)" :class="['border-b bg-card px-3 py-1.5', ...cellClass(c)]">{{ fmt(c.field.key, r[c.field.key]) }}</td>
                  </tr>
                </template>
              </template>
            </tbody>
            <tbody v-else>
              <tr v-for="r in rows" :key="r.id" class="hover:[&>td]:bg-accent/50">
                <td v-for="c in ordered" :key="c.field.key" :style="at(c)" :class="['border-b bg-card px-3 py-1.5', ...cellClass(c)]">{{ fmt(c.field.key, r[c.field.key]) }}</td>
              </tr>
              <tr v-if="!rows.length"><td :colspan="ordered.length" class="px-3 py-10 text-center text-muted-foreground">No rows match.</td></tr>
            </tbody>
            <tfoot v-if="footer && rows.length">
              <tr>
                <td v-for="(c, i) in ordered" :key="c.field.key" :style="at(c)" :class="['sticky bottom-0 border-t-2 bg-muted px-3 py-2 font-semibold', c.left === null ? 'z-20' : 'z-30', isNumeric(c.field) && 'tnum text-right']">
                  <span v-if="i === 0 && !isNumeric(c.field)" class="text-xs font-medium text-muted-foreground">{{ group ? 'All groups' : 'All rows' }}</span>
                  <template v-else-if="isNumeric(c.field)">{{ total(rows, c.field.key) }}</template>
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </ListCard>
    </div>
    <!-- Drawn in its place at every width: a demo has no page of its own for the panel to come over. -->
    <ReportPanel v-model:part="part" :parts="['chart', 'table']" wide>
      <ReportChartSettings v-if="part === 'chart'" v-model="chart" v-model:shown="showChart" :def="def" />
      <ReportTableSettings v-else v-model:columns="columns" v-model:group="group" v-model:folded="folded" v-model:footer="footer" :strip="false" :all="true" :def="def" :counts="groupCounts" />
    </ReportPanel>
  </div>
</template>
