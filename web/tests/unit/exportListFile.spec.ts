import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { exportListFile, exportQuery, type ExportableList } from '@/components/app/list-card'
import { API_URL, apiContext, apiHooks, toQuery } from '@/app/lib/api'
import { i18n } from '@/app/i18n'

const toastSpy = vi.hoisted(() => vi.fn())
vi.mock('@/components/app/toast', () => ({ toast: toastSpy }))

/** A list controller's view, as useListQuery exposes it. */
function view(over: Partial<{ filters: ExportableList['filters']['value']; sort: string; order: 'asc' | 'desc'; search: string; scope: ExportableList['scope']['value'] }> = {}): ExportableList {
  return {
    filters: ref(over.filters ?? { status: { operator: 'in', value: ['open'] } }),
    sort: ref(over.sort ?? 'at'),
    order: ref(over.order ?? 'desc'),
    search: ref(over.search ?? ' neema '),
    scope: ref(over.scope ?? { assignee: ['u-1'] }),
  }
}

describe('exportQuery', () => {
  afterEach(() => {
    i18n.global.locale.value = 'en'
  })

  it('sends the list call\'s filters, search and sort, the scope keys and the language; no page and no columns', () => {
    expect(exportQuery(view())).toEqual({
      filters: { status: { operator: 'in', value: ['open'] }, assignee: { operator: 'in', value: ['u-1'] }, search: { operator: 'contains', value: 'neema' } },
      params: { sort: 'at', order: 'desc' },
      scope: ['assignee'],
      lang: 'en',
    })
    i18n.global.locale.value = 'sw'
    const q = exportQuery(view({ filters: {}, search: '', scope: {} }))
    expect(q).toEqual({ filters: {}, params: { sort: 'at', order: 'desc' }, scope: [], lang: 'sw' })
    expect(toQuery(exportQuery(view()))).toContain('scope%5B%5D=assignee')
  })

  it('a URL filter on the scope key cannot widen the scope', () => {
    const q = exportQuery(view({ filters: { assignee: { operator: 'in', value: ['someone-else'] } } }))
    expect(q.filters).toEqual({ assignee: { operator: 'in', value: ['u-1'] }, search: { operator: 'contains', value: 'neema' } })
  })
})

describe('exportListFile', () => {
  const fetchSpy = vi.fn()
  const click = vi.fn()
  let created: string[] = []
  beforeEach(() => {
    toastSpy.mockReset()
    fetchSpy.mockReset()
    click.mockReset()
    created = []
    vi.stubGlobal('fetch', fetchSpy)
    Object.assign(apiContext, { token: 'tok', organization: 'kilima-retail', locationId: null })
    URL.createObjectURL = vi.fn(() => 'blob:x')
    URL.revokeObjectURL = vi.fn()
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      created.push(this.download)
      click()
    })
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    Object.assign(apiContext, { token: null, organization: null, locationId: null })
  })

  it('starts a run with the view and the session\'s token, and toasts Export started with Open', async () => {
    fetchSpy.mockResolvedValue(new Response(JSON.stringify({ data: { uuid: 'r-1', title: 'Neema Kimaro - tasks - 2026-10-10' } }), { status: 202, headers: { 'Content-Type': 'application/json' } }))
    const title = await exportListFile('/tasks/export', view())
    expect(title).toBe('Neema Kimaro - tasks - 2026-10-10')
    const [url, init] = fetchSpy.mock.calls[0]
    expect(String(url)).toBe(`${API_URL}/tasks/export`)
    expect(init.method).toBe('POST')
    const body = JSON.parse(String(init.body))
    expect(body.filters.assignee.value).toEqual(['u-1'])
    expect(body.params).toEqual({ sort: 'at', order: expect.any(String) })
    expect(JSON.stringify(body)).not.toContain('per_page')
    expect(init.headers).toMatchObject({ Authorization: 'Bearer tok', 'X-Organization': 'kilima-retail', 'Content-Type': 'application/json' })
    expect(created).toEqual([]) // nothing saved now: the file comes with the run
    expect(toastSpy).toHaveBeenCalledWith('Export started', expect.objectContaining({ actions: [expect.objectContaining({ label: 'Open' })] }))
  })

  it('an API with no runs sends the file at once: saved under its name', async () => {
    fetchSpy.mockResolvedValue(new Response('"Date","Task"\n"10 Oct, 12:00","TK-0001"', { status: 200, headers: { 'Content-Type': 'text/csv; charset=utf-8', 'Content-Disposition': 'attachment; filename="Neema Kimaro - tasks - 2026-10-10.csv"' } }))
    expect(await exportListFile('/tasks/export', view())).toBe('Neema Kimaro - tasks - 2026-10-10.csv')
    expect(created).toEqual(['Neema Kimaro - tasks - 2026-10-10.csv'])
    expect(toastSpy).toHaveBeenCalledWith('File saved', 'Neema Kimaro - tasks - 2026-10-10.csv', 'Download')
  })

  it('a refused or failed download toasts the failure and saves nothing', async () => {
    fetchSpy.mockResolvedValue(new Response('{"message":"Forbidden"}', { status: 403 }))
    expect(await exportListFile('/quotes/export', view(), 'quotes.csv')).toBeNull()
    expect(click).not.toHaveBeenCalled()
    expect(toastSpy).toHaveBeenCalledWith('Download not available here', expect.objectContaining({ description: 'quotes.csv', tone: 'danger' }))

    fetchSpy.mockRejectedValue(new TypeError('offline'))
    expect(await exportListFile('/quotes/export', view())).toBeNull()
    expect(toastSpy).toHaveBeenLastCalledWith('Download not available here', expect.objectContaining({ tone: 'danger' }))
  })

  it('a 401 signs the user out, as every API call does', async () => {
    const onUnauthorized = vi.fn()
    apiHooks.onUnauthorized = onUnauthorized
    fetchSpy.mockResolvedValue(new Response('{}', { status: 401 }))
    await exportListFile('/tasks/export', view())
    expect(onUnauthorized).toHaveBeenCalled()
    apiHooks.onUnauthorized = null
  })
})
