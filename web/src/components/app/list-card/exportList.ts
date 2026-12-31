import type { Filters, SortOrder } from '@/components/app/list-toolbar/types'
import { toast } from '@/components/app/toast'
import { toListRequest, type ListScope } from '@/app/composables/useListQuery'
import { i18n } from '@/app/i18n'
import { API_URL, ApiError, apiContext, apiHeaders, apiHooks } from '@/app/lib/api'
import { refusal } from '@/app/lib/refused'

/*
 * Export and Copy link for a ListCard (prototype exportList / downloadCsv / copyLink). A server list's Export is
 * the whole file of its current view, built by the API (exportListFile): every row the search, filters, sort and
 * scope match, not just the page shown, with the parent in the file name ("Arusha Branch - users - 2026-10-15.csv"). A list
 * that holds all its rows in the browser (statements, demos) still writes its CSV here (exportList / downloadCsv). The
 * link is the current address, which carries the route, record, tab, search, sort and filters.
 */
const t = (k: string): string => (i18n.global as unknown as { t: (key: string) => string }).t(k)

/** One CSV column: its header and how a row gives its value. */
export type CsvColumn<T> = [label: string, value: (row: T) => unknown]

/** A cell as CSV text: quoted, quotes doubled, and a leading =, +, -, @ (formula) neutralised unless it is a number. */
export function csvCell(v: unknown): string {
  let s = v === null || v === undefined ? '' : String(v)
  if (/^[=+\-@\t\r]/.test(s) && !/^[+-]?\d+(\.\d+)?$/.test(s)) s = `'${s}`
  return `"${s.replace(/"/g, '""')}"`
}

export function toCsv(rows: unknown[][]): string {
  return rows.map((r) => r.map(csvCell).join(',')).join('\n')
}

/** "Shop - users - 2026-10-15.csv": the parent (scoped lists), the list, today; only safe characters. */
export function exportFileName(base: string, scopeName?: string, now: Date = new Date()): string {
  const day = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
  return `${`${scopeName ? `${scopeName} - ` : ''}${base} - ${day}`.replace(/[^\w .-]+/g, '').replace(/\s+/g, ' ').trim()}.csv`
}

/** Hands a file to the browser's downloads. */
function saveFile(blob: Blob, name: string): void {
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = name
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 0)
}

const saved = (name: string) => toast(t('listCard.fileSaved'), name, 'Download')
const failed = (name: string, why = '') => toast(t('listCard.downloadFailed'), { description: why || name, icon: 'TriangleAlert', tone: 'danger' })

/** Saves a CSV file in the browser and toasts its name. */
export function downloadCsv(name: string, rows: unknown[][]): void {
  try {
    saveFile(new Blob([toCsv(rows)], { type: 'text/csv;charset=utf-8' }), name)
    saved(name)
  } catch {
    failed(name)
  }
}

/** What a server export needs of a list controller (useListQuery): its view. */
export interface ExportableList {
  filters: { value: Filters }
  sort: { value: string }
  order: { value: SortOrder }
  search: { value: string }
  scope: { value: ListScope }
}

/**
 * The export request: exactly the list call's filters (the scope, the user's, the search) and its sort, plus
 * `scope` (the filter keys that are the parent: the API drops the parent's column and names the file after it) and
 * `lang` (the headers' language). No page: the file has every row. No columns: each list's are declared on the API.
 */
export function exportQuery(list: ExportableList): Record<string, unknown> {
  const req = toListRequest({ page: 1, perPage: 100, sort: list.sort.value, order: list.order.value, search: list.search.value, filters: list.filters.value }, list.scope.value)
  const params = req.params as { sort: string; order: SortOrder }
  const locale = (i18n.global.locale as unknown as { value?: string }).value ?? String(i18n.global.locale)
  return { filters: req.filters, params: { sort: params.sort, order: params.order }, scope: Object.keys(list.scope.value), lang: locale }
}

/** The file name from Content-Disposition (filename*=UTF-8''… or filename="…"), or null. */
export function fileNameFrom(disposition: string | null): string | null {
  if (!disposition) return null
  const star = disposition.match(/filename\*\s*=\s*(?:UTF-8'')?([^;]+)/i)
  if (star) {
    try {
      return decodeURIComponent(star[1].trim().replace(/^"|"$/g, ''))
    } catch {
      /* a malformed encoding: fall back to the plain name */
    }
  }
  const plain = disposition.match(/filename\s*=\s*"([^"]*)"|filename\s*=\s*([^;]+)/i)
  const name = plain ? (plain[1] ?? plain[2] ?? '').trim() : ''
  return name || null
}

/**
 * Export of a server list: POST {path} with the view, as a run made in the background. The API answers 202 with
 * the run: "Export started", with Open to its page, and a notification when the file is ready. An API with no runs
 * (the module that keeps them switched off) sends the file at once instead, saved under its name as before ("File
 * saved" / "Download failed"). `path` is the list's export endpoint ('/tasks/list/export', '/roles/{uuid}/holders/export').
 * Resolves to the run's title or the file's name, or null when it failed.
 */
export async function exportListFile(path: string, list: ExportableList, fallbackName = 'export.csv'): Promise<string | null> {
  let name = fallbackName
  try {
    const res = await fetch(`${API_URL}${path}`, {
      method: 'POST',
      headers: { ...apiHeaders('application/json, text/csv'), 'Content-Type': 'application/json' },
      body: JSON.stringify(exportQuery(list)),
    })
    if (res.status === 401 && apiContext.token) apiHooks.onUnauthorized?.()
    if (!res.ok) throw new ApiError(res.status, refusal(res.status, await res.json().catch(() => null)) ?? '')
    if (res.status === 202) {
      const run = ((await res.json()) as { data?: { uuid: string; title?: string } }).data
      if (!run?.uuid) throw new Error('no run')
      started(run.uuid)
      return run.title ?? name
    }
    name = fileNameFrom(res.headers.get('Content-Disposition')) ?? fallbackName
    saveFile(await res.blob(), name)
    saved(name)
    return name
  } catch (e) {
    failed(name, e instanceof ApiError ? e.message : '')
    return null
  }
}

/** "Export started": Open goes to the run's page (loaded when clicked, so this file stays free of the router). */
function started(uuid: string) {
  toast(t('listCard.exportStarted'), {
    description: t('listCard.exportStartedBody'),
    icon: 'Clock',
    duration: 8000,
    actions: [{ label: t('listCard.exportOpen'), onClick: () => void import('@/app/router').then(({ router }) => router.push(`/${apiContext.organization ?? ''}/reports/runs/${uuid}`)) }],
  })
}

/** CSV of exactly the rows shown (`rows`), with these columns; the parent's name goes into the file name. */
export function exportList<T>(rows: readonly T[], cols: CsvColumn<T>[], base: string, scopeName?: string): string {
  const name = exportFileName(base, scopeName)
  downloadCsv(name, [cols.map((c) => c[0]), ...rows.map((r) => cols.map((c) => c[1](r)))])
  return name
}

/** Copies a link to this view (default: the current address) and toasts it; a blocked clipboard shows the link. */
export async function copyLink(url: string = window.location.href): Promise<boolean> {
  const short = url.length > 80 ? `${url.slice(0, 80)}…` : url
  try {
    await navigator.clipboard.writeText(url)
    toast(t('listCard.linkCopied'), short, 'ClipboardCheck')
    return true
  } catch {
    toast(t('listCard.copyBlocked'), { description: url, icon: 'TriangleAlert' })
    return false
  }
}
