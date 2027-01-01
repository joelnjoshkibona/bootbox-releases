import { intl } from '@/app/i18n'
import { money } from '@/components/app/doc-lines'
import type { QuickTab } from '@/components/app/list-card'
import type { Filters, SortOrder } from '@/components/app/list-toolbar/types'

/*
 * what the report viewer knows of a report comes from its definition (GET /reports/view/{key}): its fields,
 * its quick-tab field and its sorts. The viewer names no field of its own; these helpers turn a definition into tabs,
 * columns and totals.
 */
export type FieldType = 'text' | 'number' | 'money' | 'date'
export type Aggregate = 'sum' | 'avg' | 'count' | 'min' | 'max'
export const AGGREGATES: Aggregate[] = ['sum', 'avg', 'count', 'min', 'max']

export interface ReportField {
  key: string
  label: string
  type: FieldType
  group: boolean
  agg: Aggregate | null
}

export interface ReportDefinition {
  key: string
  name: string
  description: string
  module: string
  fields: ReportField[]
  /** the quick-tab field, with fixed values in their order, or null (no quick tabs). */
  quick: { key: string; values: string[] | null } | null
  /** the sorts offered (the list contract's allowlisted sorts). */
  sorts: { value: string; label: string }[]
  /** how the report opens with no default view (its columns, totals, group, sort and chart); null, the viewer's own. */
  view?: Partial<ViewState> | null
  /** Above this many rows "All rows" offers an export instead (the report_all_rows_limit setting). */
  all_rows_limit: number
  /** A PDF export holds at most this many rows. */
  pdf_rows_limit: number
  /** The saved views this user can use: their own and the shared ones. */
  views: ReportView[]
}

/* ---- Chart builder */
export type ChartType = 'column' | 'bar' | 'line' | 'area' | 'pie' | 'scatter' | 'kpi'
export const CHART_TYPES: { value: ChartType; icon: string }[] = [
  { value: 'column', icon: 'ChartColumn' },
  { value: 'bar', icon: 'ChartBar' },
  { value: 'line', icon: 'ChartLine' },
  { value: 'area', icon: 'ChartArea' },
  { value: 'pie', icon: 'ChartPie' },
  { value: 'scatter', icon: 'ChartScatter' },
  { value: 'kpi', icon: 'Hash' },
]
export type Bucket = 'day' | 'week' | 'month'

export interface Measure {
  key: string
  agg: Aggregate
}

export interface ChartState {
  type: ChartType
  /** The X axis (or the slices of a pie): a field the report groups by. */
  x: string
  /** A date X axis by day, week or month. */
  bucket: Bucket
  ys: Measure[]
  /** Split by another groupable field (one measure only); '' for none. */
  series: string
  /** The largest N categories; 0 for all. */
  top: number
  labels: boolean
}

/** GET …/chart: the categories in order, and one series per measure (or per value of the split). */
export interface ChartResult {
  categories: string[]
  series: { key: string; agg: Aggregate; name: string | null; data: (number | null)[] }[]
  truncated: boolean
}

/* ---- Group */
export interface GroupRow {
  value: string
  rows: number
  totals: Record<string, { agg: Aggregate; value: number | null }>
}
export interface GroupsResult {
  field: string
  data: GroupRow[]
  meta: { total: number; page: number; per_page: number; last_page: number }
}

/* ---- Saved views */
/** Everything a view saves: the list's filters and sort, the columns, pins, totals, grouping, and the chart with whether it shows. Never the search. */
export interface ViewState extends ColumnState {
  group: string
  folded: boolean
  strip: boolean
  footer: boolean
  /** Every row on one page. */
  all: boolean
  filters: Filters
  sort: string
  order: SortOrder
  chart: ChartState | null
  show_chart: boolean
}

export interface ReportView {
  uuid: string
  name: string
  shared: boolean
  is_default: boolean
  /** The signed-in user's own view (they may change or delete it). */
  mine: boolean
  owner: string | null
  state: ViewState
  updated_at: string | null
}

/* ---- Runs of an export */
export type ExportFormat = 'xlsx' | 'csv' | 'pdf'
export type RunStatus = 'pending' | 'running' | 'completed' | 'failed' | 'canceled' | 'expired'
/** What a batch run did: rows done, and the skipped ones with why (the first 200 kept). */
export interface BulkResult {
  done: number
  skipped: { uuid: string; label: string; reason: string }[]
  skipped_count: number
  rows: number
  /** An import's: the counts beside `done` (new records), and the file of the rows that did not go in. */
  updated?: number
  skipped_existing?: number
  wrong?: number
  rows_file?: { name: string; size: number }
}

export interface ReportRun {
  uuid: string
  /** JOB-0041: the run's number, as its page and My exports and reports show it. */
  number?: string
  /** The user's own run; someone else's, opened from Queue, is read only (no Cancel, no Run again). */
  mine?: boolean
  type: string
  status: RunStatus
  title: string
  report: string | null
  format: ExportFormat
  params: Record<string, unknown>
  /** 0–100 while it runs, 100 when done, null otherwise. */
  progress: number | null
  /** An export's file; a batch's (type `bulk`) rows done and skipped, with why. */
  result: ({ file: string; format: ExportFormat; rows: number; size: number; preview?: RunPreview } & Partial<BulkResult>) | (BulkResult & { file?: undefined; size?: undefined; preview?: undefined }) | null
  error_message: string | null
  created_at: string | null
  finished_at: string | null
  /** When the file is deleted (kept `keep_days` days, then the run reads expired). */
  expires_at: string | null
  keep_days: number
}

/** The first rows of a run's file, as its page shows them. */
export interface RunPreview {
  columns: string[]
  rows: string[][]
}

/** My exports and reports: the tabs and one page of a tab. */
export type RunsTab = 'running' | 'ready' | 'failed'
export interface RunsPage {
  data: ReportRun[]
  counts: Record<RunsTab, number>
  meta: { page: number; per_page: number; total: number; last_page: number }
}

/** A row of GET /reports/catalog. */
export interface CatalogRow {
  key: string
  name: string
  description: string
  module: string
  fields: number
}

/** GET …/counts: All (without the tab's own filter) and each value's count. */
export interface QuickCounts {
  field: string | null
  all: number
  values: { value: string; count: number }[]
}

/** GET …/aggregate: totals over every row the view matches, whatever the page. */
export interface AggregateResult {
  rows: number
  totals: Record<string, { agg: Aggregate; value: number | null }>
}

export const isNumeric = (f: ReportField) => f.type === 'number' || f.type === 'money'

/**
 * the quick tabs, "All" plus the quick field's values with their counts; none when the report names no quick
 * field. Fixed values keep their order; otherwise the values the server counted, as it sorted them.
 */
export function quickTabs(def: ReportDefinition, counts: QuickCounts | null, allLabel: string): QuickTab[] | undefined {
  if (!def.quick) return undefined
  const counted = new Map((counts?.values ?? []).map((v) => [v.value, v.count]))
  const values = def.quick.values ?? (counts?.values ?? []).map((v) => v.value)
  return [{ value: 'all', label: allLabel, count: counts ? counts.all : null }, ...values.map((v) => ({ value: v, label: v, count: counts ? (counted.get(v) ?? 0) : null }))]
}

/** The columns a user sees, the ones pinned to the left, and each number column's total. */
export interface ColumnState {
  cols: string[]
  pinned: string[]
  aggs: Record<string, Aggregate | ''>
}

/** Every field shown, the first one pinned, each number field totalled as the report says. */
export function defaultColumns(def: ReportDefinition): ColumnState {
  return {
    cols: def.fields.map((f) => f.key),
    pinned: def.fields.length ? [def.fields[0].key] : [],
    aggs: Object.fromEntries(def.fields.filter(isNumeric).map((f) => [f.key, f.agg ?? ''])),
  }
}

export function toggleColumn(s: ColumnState, key: string): ColumnState {
  if (s.cols.includes(key)) {
    if (s.cols.length === 1) return s
    return { ...s, cols: s.cols.filter((k) => k !== key), pinned: s.pinned.filter((k) => k !== key) }
  }
  return { ...s, cols: [...s.cols, key] }
}

export function moveColumn(s: ColumnState, key: string, by: -1 | 1): ColumnState {
  const i = s.cols.indexOf(key)
  const j = i + by
  if (i < 0 || j < 0 || j >= s.cols.length) return s
  const cols = [...s.cols]
  cols.splice(j, 0, cols.splice(i, 1)[0])
  return { ...s, cols }
}

export function togglePin(s: ColumnState, key: string): ColumnState {
  if (s.pinned.includes(key)) return { ...s, pinned: s.pinned.filter((k) => k !== key) }
  return s.cols.includes(key) ? { ...s, pinned: [...s.pinned, key] } : s
}

/** Width of a column in px: wide enough for its kind of value. */
export const columnWidth = (f: ReportField) => (f.type === 'text' ? 180 : f.type === 'date' ? 132 : 136)

/** The shown fields, pinned ones first, each with its left offset when pinned. */
export function orderedColumns(def: ReportDefinition, s: ColumnState): { field: ReportField; left: number | null }[] {
  const byKey = new Map(def.fields.map((f) => [f.key, f]))
  const shown = s.cols.map((k) => byKey.get(k)).filter((f): f is ReportField => !!f)
  const ordered = [...shown.filter((f) => s.pinned.includes(f.key)), ...shown.filter((f) => !s.pinned.includes(f.key))]
  let x = 0
  return ordered.map((field) => {
    if (!s.pinned.includes(field.key)) return { field, left: null }
    const left = x
    x += columnWidth(field)
    return { field, left }
  })
}

/** A total over the rows shown (the totals row under the table). */
export function totalOf(rows: Record<string, unknown>[], key: string, agg: Aggregate): number {
  const values = rows.map((r) => r[key]).filter((v) => v !== null && v !== undefined && v !== '').map(Number).filter((v) => Number.isFinite(v))
  if (agg === 'count') return values.length
  if (!values.length) return 0
  if (agg === 'sum') return values.reduce((a, b) => a + b, 0)
  if (agg === 'avg') return values.reduce((a, b) => a + b, 0) / values.length
  return agg === 'min' ? Math.min(...values) : Math.max(...values)
}

/** A cell as text: money to the cent when it is not whole, numbers to two places at most, dates as the day. */
export function formatCell(f: ReportField, v: unknown, locale = 'en'): string {
  if (v === null || v === undefined || v === '') return '–'
  if (f.type === 'money') return money(Number(v))
  if (f.type === 'number') return (Math.round(Number(v) * 100) / 100).toLocaleString(intl(locale))
  if (f.type === 'date') {
    const d = new Date(String(v).replace(' ', 'T'))
    return Number.isNaN(d.getTime()) ? String(v) : d.toLocaleDateString(intl(locale), { day: 'numeric', month: 'short', year: 'numeric' })
  }
  return String(v)
}

export const groupFields = (def: ReportDefinition) => def.fields.filter((f) => f.group)
export const numberFields = (def: ReportDefinition) => def.fields.filter(isNumeric)

/** The report's own chart: its first groupable field (a date by month) against its first number field's total. */
export function defaultChart(def: ReportDefinition): ChartState | null {
  const x = groupFields(def).find((f) => f.type !== 'date') ?? groupFields(def)[0]
  const y = numberFields(def)[0]
  if (!x) return null
  return { type: y ? 'column' : 'kpi', x: x.key, bucket: 'month', ys: y ? [{ key: y.key, agg: y.agg ?? 'sum' }] : [], series: '', top: 0, labels: false }
}

/** The viewer's own layout: every column, the first sort, the report's own chart. */
function plainState(def: ReportDefinition): ViewState {
  return { ...defaultColumns(def), group: '', folded: false, strip: false, footer: true, all: false, filters: {}, sort: def.sorts[0]?.value ?? '', order: 'desc', chart: defaultChart(def), show_chart: true }
}

/** The report as it opens with no saved view: the view the report declares, else the viewer's own layout. */
export function defaultState(def: ReportDefinition): ViewState {
  const plain = plainState(def)
  return def.view ? cleanState(def, def.view, plain) : plain
}

/**
 * A saved view as this report can show it today: anything the report no longer has (a removed field, a sort it no
 * longer offers, a group or chart field that cannot group) falls back to the report's own default.
 */
export function cleanState(def: ReportDefinition, s: Partial<ViewState>, base: ViewState = defaultState(def)): ViewState {
  const keys = new Set(def.fields.map((f) => f.key))
  const groupable = new Set(groupFields(def).map((f) => f.key))
  const numeric = new Set(numberFields(def).map((f) => f.key))
  const cols = (s.cols ?? []).filter((k) => keys.has(k))
  const chart = s.chart && groupable.has(s.chart.x) && CHART_TYPES.some((t) => t.value === s.chart!.type)
    ? { ...base.chart!, ...s.chart, ys: (s.chart.ys ?? []).filter((y) => numeric.has(y.key) && AGGREGATES.includes(y.agg)), series: groupable.has(s.chart.series) ? s.chart.series : '' }
    : base.chart
  if (chart && !chart.ys.length && base.chart?.ys.length) chart.ys = [...base.chart.ys]
  return {
    cols: cols.length ? cols : base.cols,
    pinned: (s.pinned ?? []).filter((k) => cols.includes(k)),
    aggs: { ...base.aggs, ...Object.fromEntries(Object.entries(s.aggs ?? {}).map(([k, a]) => [k, a ?? ''] as const).filter(([k, a]) => numeric.has(k) && (a === '' || AGGREGATES.includes(a as Aggregate)))) },
    group: s.group && groupable.has(s.group) ? s.group : '',
    folded: !!s.folded,
    strip: !!s.strip,
    footer: s.footer ?? true,
    all: !!s.all,
    filters: Object.fromEntries(Object.entries(s.filters ?? {}).filter(([k]) => k === 'search' || keys.has(k))),
    sort: s.sort && def.sorts.some((o) => o.value === s.sort) ? s.sort : base.sort,
    order: s.order === 'asc' ? 'asc' : 'desc',
    chart,
    show_chart: s.show_chart ?? true,
  }
}

/** The view a report opens on: the user's own default, else a shared default, else none (the report's own). */
export function openingView(views: ReportView[]): ReportView | null {
  return views.find((v) => v.mine && v.is_default) ?? views.find((v) => v.is_default) ?? null
}

/** The same value whatever order its keys came in: a database gives a saved view's keys back in an order of its own. */
const canonical = (v: unknown): string =>
  JSON.stringify(v, (_, x: unknown) => (x && typeof x === 'object' && !Array.isArray(x) ? Object.fromEntries(Object.entries(x).sort(([a], [b]) => (a < b ? -1 : 1))) : x))

/** True when the state differs from the view it came from (Save is offered). */
export const changedFrom = (state: ViewState, view: Partial<ViewState> | null, def: ReportDefinition) =>
  canonical(state) !== canonical(view ? cleanState(def, view) : defaultState(def))

/**
 * What a chart shows, in words: "Size by kind", "Average of unit price by week, split by category". A plain sum goes
 * by its field alone.
 */
export function chartSays(def: ReportDefinition, c: ChartState, t: (key: string, named?: Record<string, unknown>) => string): string {
  const label = (key: string) => (def.fields.find((f) => f.key === key)?.label ?? key).toLowerCase()
  const what = c.ys.map((y) => (y.agg === 'sum' ? label(y.key) : t('reports.viewer.aggOf', { agg: t(`reports.agg.${y.agg}`).toLowerCase(), field: label(y.key) }))).join(t('reports.chart.says.and'))
  const x = def.fields.find((f) => f.key === c.x)
  let says = what
  if (c.type !== 'kpi' && x) {
    says = t('reports.chart.says.by', { what, by: x.type === 'date' ? t(`reports.chart.buckets.${c.bucket}`).toLowerCase() : label(c.x) })
    if (c.top && x.type !== 'date') says = t('reports.chart.says.top', { what: says, n: c.top })
    if (c.series) says = t('reports.chart.says.split', { what: says, field: label(c.series) })
  }
  return says.charAt(0).toUpperCase() + says.slice(1)
}

/** A category on the chart or a group's value as text: a day or a month as a date, an empty value as "(none)". */
export function categoryLabel(f: ReportField | undefined, v: string, bucket: Bucket, none: string, locale = 'en'): string {
  if (v === '' || v === null || v === undefined) return none
  if (f?.type !== 'date') return String(v)
  const loc = intl(locale)
  if (/^\d{4}-\d{2}$/.test(v)) return new Date(`${v}-01T00:00:00`).toLocaleDateString(loc, { month: 'short', year: 'numeric' })
  const d = new Date(`${v.slice(0, 10)}T00:00:00`)
  if (Number.isNaN(d.getTime())) return v
  return d.toLocaleDateString(loc, bucket === 'week' ? { day: 'numeric', month: 'short' } : { day: 'numeric', month: 'short', year: 'numeric' })
}

/** The key a row's group value has (a date groups by its day), the same value the server groups by. */
export function groupKeyOf(f: ReportField, v: unknown): string {
  if (v === null || v === undefined) return ''
  return f.type === 'date' ? String(v).slice(0, 10) : String(v)
}
