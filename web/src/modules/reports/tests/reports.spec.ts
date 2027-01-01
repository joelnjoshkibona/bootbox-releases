import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { changedFrom, chartSays, cleanState, defaultChart, defaultColumns, defaultState, formatCell, groupKeyOf, moveColumn, openingView, orderedColumns, quickTabs, toggleColumn, togglePin, totalOf, type ChartState, type ReportDefinition, type ReportView, type ViewState } from '@/modules/reports/pages/report'

const def = (over: Partial<ReportDefinition> = {}): ReportDefinition => ({
  key: 'files',
  name: 'Files',
  description: '',
  module: 'Media',
  fields: [
    { key: 'name', label: 'File', type: 'text', group: false, agg: null },
    { key: 'kind', label: 'Kind', type: 'text', group: true, agg: null },
    { key: 'size', label: 'Size', type: 'number', group: false, agg: 'sum' },
    { key: 'uploaded_at', label: 'Uploaded', type: 'date', group: true, agg: null },
  ],
  quick: { key: 'kind', values: ['Image', 'PDF', 'Video'] },
  sorts: [{ value: 'uploaded_at', label: 'Uploaded' }],
  all_rows_limit: 5000,
  pdf_rows_limit: 5000,
  views: [],
  ...over,
})

describe('a report declares its quick tabs', () => {
  it('without fixed values takes the values the server counted', () => {
    const tabs = quickTabs(def({ quick: { key: 'kind', values: null } }), { field: 'kind', all: 2, values: [{ value: 'A', count: 1 }, { value: 'B', count: 1 }] }, 'All')
    expect(tabs?.map((x) => x.value)).toEqual(['all', 'A', 'B'])
  })

  it('the report pages name no field of their own', () => {
    for (const page of ['ReportsPage.vue', 'ReportPage.vue', 'ReportViewer.vue', 'ReportTableSettings.vue']) {
      const src = readFileSync(resolve(__dirname, '../pages', page), 'utf8')
      expect(src, page).not.toMatch(/['"`](kind|size|uploaded_at|uploaded_by|extension)['"`]/)
    }
  })
})

describe('columns and totals', () => {
  it('hides, moves and pins; never hides the last column', () => {
    let s = defaultColumns(def())
    s = toggleColumn(s, 'name')
    expect(s.cols).toEqual(['kind', 'size', 'uploaded_at'])
    expect(s.pinned).toEqual([])
    s = moveColumn(s, 'uploaded_at', -1)
    expect(s.cols).toEqual(['kind', 'uploaded_at', 'size'])
    s = togglePin(s, 'size')
    expect(orderedColumns(def(), s).map((c) => [c.field.key, c.left])).toEqual([['size', 0], ['kind', null], ['uploaded_at', null]])
    const one = { cols: ['kind'], pinned: [], aggs: {} }
    expect(toggleColumn(one, 'kind')).toBe(one)
  })

  it('totals the rows shown', () => {
    const rows = [{ size: 10 }, { size: 30 }, { size: null }]
    expect(totalOf(rows, 'size', 'sum')).toBe(40)
    expect(totalOf(rows, 'size', 'avg')).toBe(20)
    expect(totalOf(rows, 'size', 'count')).toBe(2)
    expect(totalOf(rows, 'size', 'max')).toBe(30)
  })

  it('formats cells by type', () => {
    const [name, , size, date] = def().fields
    expect(formatCell(name, null)).toBe('–')
    expect(formatCell(size, 1234.567)).toBe('1,234.57')
    expect(formatCell({ ...size, type: 'money' }, 1234.567)).toBe('1,234.57')
    expect(formatCell({ ...size, type: 'money' }, 1235)).toBe('1,235')
    expect(formatCell(date, '2026-11-14 09:30:00')).toBe('14 Nov 2026')
  })
})

describe('saved views', () => {
  const view = (over: Partial<ReportView> = {}): ReportView => ({ uuid: 'v', name: 'V', shared: false, is_default: false, mine: true, owner: 'Amina', state: defaultState(def()), updated_at: null, ...over })

  it('opens on my default, else a shared default, else the report as it comes', () => {
    expect(openingView([view({ uuid: 'a', is_default: true, mine: false }), view({ uuid: 'b', is_default: true })])?.uuid).toBe('b')
    expect(openingView([view({ uuid: 'a', is_default: true, mine: false }), view({ uuid: 'b' })])?.uuid).toBe('a')
    expect(openingView([view({ uuid: 'b' })])).toBeNull()
  })

  it('a report that declares its view opens on it, the rest the viewer\'s own', () => {
    const d = def({ view: { cols: ['name', 'size'], pinned: ['name'], chart: { type: 'bar', x: 'kind', ys: [{ key: 'size', agg: 'avg' }] } as never } })
    const s = defaultState(d)
    expect(s.cols).toEqual(['name', 'size'])
    expect(s.pinned).toEqual(['name'])
    expect(s.sort).toBe('uploaded_at')
    expect(s.chart).toEqual({ type: 'bar', x: 'kind', bucket: 'month', ys: [{ key: 'size', agg: 'avg' }], series: '', top: 0, labels: false })
    expect(changedFrom(s, null, d)).toBe(false)
    // a saved view that leaves the columns out takes the report's
    expect(cleanState(d, { group: 'kind' }).cols).toEqual(['name', 'size'])
  })

  it('a saved view keeps only what the report still has', () => {
    const old = { ...defaultState(def()), cols: ['gone', 'size'], pinned: ['gone', 'size'], aggs: { size: 'max', gone: 'sum' }, group: 'size', sort: 'gone', filters: { gone: { operator: 'eq', value: 1 }, kind: { operator: 'in', value: ['PDF'] } }, chart: { type: 'pie', x: 'gone', bucket: 'day', ys: [], series: '', top: 0, labels: true } } as unknown as ViewState
    const s = cleanState(def(), old)
    expect(s.cols).toEqual(['size'])
    expect(s.pinned).toEqual(['size'])
    expect(s.aggs).toEqual({ size: 'max' })
    expect(s.group).toBe('')
    expect(s.sort).toBe('uploaded_at')
    expect(Object.keys(s.filters)).toEqual(['kind'])
    expect(s.chart).toEqual(defaultChart(def()))
  })

  it.each<[string, Partial<ViewState>, boolean]>([
    ['nothing', {}, false],
    ['a filter', { filters: { kind: { operator: 'in', value: ['PDF'] } } as never }, true],
    ['the sort', { order: 'asc' }, true],
    ['the grouping', { group: 'kind' }, true],
    ['the totals', { strip: true }, true],
    ['every row on one page', { all: true }, true],
    ['a column total', { aggs: { size: 'max' } }, true],
    ['the chart hidden', { show_chart: false }, true],
  ])('changing %s offers Save', (_, over, want) => {
    expect(changedFrom({ ...defaultState(def()), ...over }, null, def())).toBe(want)
  })

  it('a view just saved is not a changed one, though the server gives its keys back in another order and empty choices as null', () => {
    const d = def()
    const state: ViewState = { ...defaultState(d), aggs: { size: '' }, filters: { kind: { operator: 'in', value: ['PDF'] } } as never }
    const turned = (v: unknown): unknown => (v && typeof v === 'object' && !Array.isArray(v) ? Object.fromEntries(Object.entries(v).reverse().map(([k, x]) => [k, turned(x)])) : Array.isArray(v) ? v.map(turned) : v === '' ? null : v)
    const back = turned(state) as ViewState
    expect(changedFrom(state, back, d)).toBe(false)
    expect(cleanState(d, back).aggs).toEqual({ size: '' })
  })
})

describe('the line above the chart', () => {
  const words: Record<string, string> = { 'reports.agg.avg': 'Average', 'reports.chart.buckets.week': 'Week', 'reports.chart.says.and': ' and ' }
  const t = (k: string, n: Record<string, unknown> = {}) => words[k] ?? ({ 'reports.viewer.aggOf': `${n.agg} of ${n.field}`, 'reports.chart.says.by': `${n.what} by ${n.by}`, 'reports.chart.says.top': `${n.what}, top ${n.n}`, 'reports.chart.says.split': `${n.what}, split by ${n.field}` }[k] ?? k)
  const d = def()
  const size = d.fields[2].label.toLowerCase(), kind = d.fields[1].label.toLowerCase()
  const cap = (x: string) => x.charAt(0).toUpperCase() + x.slice(1)
  it.each([
    [{ type: 'column', x: 'kind' }, cap(`${size} by ${kind}`)],
    [{ type: 'column', x: 'kind', top: 5 }, cap(`${size} by ${kind}, top 5`)],
    [{ type: 'line', x: 'uploaded_at', bucket: 'week', top: 5, series: 'kind', ys: [{ key: 'size', agg: 'avg' }] }, `Average of ${size} by week, split by ${kind}`],
    [{ type: 'kpi', x: 'kind', ys: [{ key: 'size', agg: 'avg' }] }, `Average of ${size}`],
  ])('%o', (over, want) => {
    expect(chartSays(d, { ...defaultChart(d)!, ...(over as Partial<ChartState>) }, t)).toBe(want)
  })
})

describe('groups and the chart read dates by their day', () => {
  const date = def().fields[3]
  it('a row groups by the same value the server groups by', () => {
    expect(groupKeyOf(date, '2026-10-05 09:00:00')).toBe('2026-10-05')
    expect(groupKeyOf(def().fields[1], null)).toBe('')
  })
})

describe('the viewer and the chart builder name no field of their own', () => {
  it.each(['ReportViewer.vue', 'ReportChart.vue', 'ReportChartSettings.vue', 'ReportTableSettings.vue', 'ReportRunPage.vue'])('%s', (file) => {
    const src = readFileSync(resolve(__dirname, '../pages', file), 'utf8')
    for (const key of ['size', 'kind', 'uploaded_at', 'mime_type', "'name'"]) expect(src).not.toContain(`r.${key}`)
    expect(src).not.toMatch(/['"](uploaded_at|mime_type|kind)['"]/)
  })

  it('Highcharts is the only chart library, loaded on demand', () => {
    const pkg = JSON.parse(readFileSync(resolve(__dirname, '../../../../package.json'), 'utf8')) as { dependencies: Record<string, string> }
    expect(Object.keys(pkg.dependencies).filter((d) => /chart|echarts|d3|plotly|recharts/i.test(d))).toEqual(['highcharts'])
    const loader = readFileSync(resolve(__dirname, '../pages/highcharts.ts'), 'utf8')
    expect(loader).toContain("import('highcharts')")
    expect(loader).toContain("import('highcharts/modules/accessibility')")
    expect(loader).toContain("import('highcharts/modules/offline-exporting')")
  })
})

describe('runs and My exports and reports', () => {
  it('counts the whole days a file is still kept, never below zero', async () => {
    const { daysLeft, isWorking } = await import('@/modules/reports/pages/runs')
    const now = Date.parse('2026-11-16T10:00:00Z')
    expect(daysLeft({ expires_at: '2026-11-23T10:00:00Z' }, now)).toBe(7)
    expect(daysLeft({ expires_at: '2026-11-16T12:00:00Z' }, now)).toBe(1)
    expect(daysLeft({ expires_at: '2026-11-15T10:00:00Z' }, now)).toBe(0)
    expect(daysLeft({ expires_at: null }, now)).toBeNull()
    expect([isWorking({ status: 'pending' }), isWorking({ status: 'running' }), isWorking({ status: 'expired' })]).toEqual([true, true, false])
  })
})
