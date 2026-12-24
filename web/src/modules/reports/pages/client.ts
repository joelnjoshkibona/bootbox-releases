import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import type { AggregateResult, CatalogRow, ChartResult, ChartState, ExportFormat, GroupsResult, QuickCounts, ReportDefinition, ReportRun, ReportView, RunsPage, RunsTab, ViewState } from '@/modules/reports/pages/report'

/* The report viewer's API: the catalog, one definition, and the strip's and tabs' figures for a view. */
type Query = Record<string, unknown>

export const reportsClient = {
  async catalog(signal?: AbortSignal): Promise<CatalogRow[]> {
    return payload<{ data: CatalogRow[] }>(await api('/reports/catalog', { signal })).data
  },
  async definition(key: string, signal?: AbortSignal): Promise<ReportDefinition> {
    return payload<ReportDefinition>(await api(`/reports/view/${encodeURIComponent(key)}`, { signal }))
  },
  async counts(key: string, query: Query, signal?: AbortSignal): Promise<QuickCounts> {
    return payload<QuickCounts>(await api(`/reports/view/${encodeURIComponent(key)}/counts`, { query, signal }))
  },
  async aggregate(key: string, query: Query, signal?: AbortSignal): Promise<AggregateResult> {
    return payload<AggregateResult>(await api(`/reports/view/${encodeURIComponent(key)}/aggregate`, { query, signal }))
  },
  /** Group: the groups of the view, paged, each with its count and subtotals (the server's). */
  async groups(key: string, query: Query, signal?: AbortSignal): Promise<GroupsResult> {
    return payload<AggregateResult & { groups: GroupsResult }>(await api(`/reports/view/${encodeURIComponent(key)}/aggregate`, { query, signal })).groups
  },
  /** How many groups each groupable field makes over the view (the Group dialog). */
  async groupCounts(key: string, query: Query, signal?: AbortSignal): Promise<Record<string, number>> {
    return payload<AggregateResult & { group_counts: Record<string, number> }>(await api(`/reports/view/${encodeURIComponent(key)}/aggregate`, { query: { ...query, group_counts: 1 }, signal })).group_counts
  },
  /** The chart's figures over every row the view matches. */
  async chart(key: string, query: Query, chart: ChartState, signal?: AbortSignal): Promise<ChartResult> {
    const { x, bucket, ys, series, top } = chart
    // The query string has no arrays of objects: the measures go as ys[0][key], ys[0][agg], …
    const measures = Object.fromEntries(ys.map((y, i) => [i, y]))
    return payload<ChartResult>(await api(`/reports/view/${encodeURIComponent(key)}/chart`, { query: { ...query, x, bucket, ys: measures, series, top }, signal }))
  },
  async saveView(key: string, body: { name: string; shared: boolean; is_default: boolean; state: ViewState }, uuid?: string): Promise<ReportView> {
    const path = `/reports/view/${encodeURIComponent(key)}/views${uuid ? `/${uuid}` : ''}`
    return payload<ReportView>(await api(path, { method: uuid ? 'PUT' : 'POST', body }))
  },
  async deleteView(key: string, uuid: string): Promise<void> {
    await api(`/reports/view/${encodeURIComponent(key)}/views/${uuid}`, { method: 'DELETE' })
  },
  /** start an export of the view; the run comes back at once (202) and is made in the background. */
  async run(key: string, body: Query & { format: ExportFormat }): Promise<ReportRun> {
    return payload<ReportRun>(await api(`/reports/view/${encodeURIComponent(key)}/run`, { method: 'POST', body }))
  },
  /** My exports and reports: the user's own runs in one tab, newest first, with each tab's count. */
  async myRuns(tab: RunsTab, page = 1, signal?: AbortSignal): Promise<RunsPage> {
    return payload<RunsPage>(await api('/reports/runs', { query: { tab, page }, signal }))
  },
  async showRun(uuid: string, signal?: AbortSignal): Promise<ReportRun> {
    return payload<ReportRun>(await api(`/reports/runs/${uuid}`, { signal }))
  },
  async rerun(uuid: string): Promise<ReportRun> {
    return payload<ReportRun>(await api(`/reports/runs/${uuid}/rerun`, { method: 'POST' }))
  },
  async cancelRun(uuid: string): Promise<ReportRun> {
    return payload<ReportRun>(await api(`/reports/runs/${uuid}/cancel`, { method: 'POST' }))
  },
  runDownloadPath: (uuid: string) => `/reports/runs/${uuid}/download`,
  rowsPath: (key: string) => `/reports/view/${encodeURIComponent(key)}/rows`,
  exportPath: (key: string) => `/reports/view/${encodeURIComponent(key)}/export`,
}
