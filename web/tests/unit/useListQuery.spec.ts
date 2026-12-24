import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, nextTick, ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { buildListQuery, defaultListFetcher, parseListQuery, toListRequest, useListQuery } from '@/app/composables/useListQuery'
import { useTabQuery } from '@/components/app/module-page'
import { cleanFilters, canApply, matchOne } from '@/components/app/list-toolbar/operators'

/** Mounts a component that runs a composable and returns what it returned. */
function withSetup<R>(router: ReturnType<typeof createRouter>, run: () => R): R {
  let out!: R
  mount(defineComponent({ setup: () => { out = run(); return () => h('div') } }), { global: { plugins: [router] } })
  return out
}

/** Mounts a component that runs useListQuery and returns the controller. */
function mountList(router: ReturnType<typeof createRouter>, endpoint: string, extra: Partial<Parameters<typeof useListQuery>[1]> = {}) {
  return withSetup(router, () => useListQuery(endpoint, { noun: 'rows', sorts: [{ value: 'name', label: 'Name' }], ...extra }))
}

const D = { perPage: 10, sort: 'name', order: 'asc' as const }

describe('list URL state', () => {
  it('round-trips filters, sort, page and search and keeps other params', () => {
    const state = { page: 2, perPage: 25, sort: 'created_at', order: 'desc' as const, search: 'kilima', filters: { status: { operator: 'in' as const, value: ['live', 'draft'] }, loc: { operator: 'in' as const, value: ['7'], below: true }, title: { operator: 'contains' as const, value: 'staff' } } }
    const q = buildListQuery(state, { tab: 'users', page: '9', 'f[old][operator]': 'eq' }, D)
    expect(q.tab).toBe('users')
    expect(q['f[old][operator]']).toBeUndefined()
    expect(q['f[status][value][]']).toEqual(['live', 'draft'])
    expect(q['f[loc][below]']).toBe('1')
    const back = parseListQuery(q as never, D)
    expect(back).toEqual(state)
  })

  it('omits defaults and reads a bare URL as the defaults', () => {
    expect(buildListQuery({ page: 1, perPage: 10, sort: 'name', order: 'asc', search: '', filters: {} }, {}, D)).toEqual({})
    expect(parseListQuery({}, D)).toEqual({ page: 1, perPage: 10, sort: 'name', order: 'asc', search: '', filters: {} })
  })

  it('builds the list request with the search filter', () => {
    const r = toListRequest({ page: 1, perPage: 10, sort: 'name', order: 'asc', search: ' amina ', filters: { loc: { operator: 'in', value: ['7'], below: false } } })
    expect(r).toEqual({ filters: { loc: { operator: 'in', value: ['7'], below: false }, search: { operator: 'contains', value: 'amina' } }, params: { page: 1, per_page: 10, sort: 'name', order: 'asc' } })
  })

  it('syncs controller actions to the URL and refetches', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/forms', component: { render: () => null } }] })
    await router.push('/forms?tab=x&page=3')
    const fetcher = vi.fn().mockResolvedValue({ data: [{ id: 1 }], meta: { total: 1 }, filterFields: [{ key: 'search', label: 'Search', type: 'text' }, { key: 'status', label: 'Status', type: 'select' }] })
    const list = mountList(router, '/forms/list', { fetcher })
    await vi.waitFor(() => expect(list.rows.value).toHaveLength(1))
    expect(list.page.value).toBe(3)
    expect(list.fields.value.map((f) => f.key)).toEqual(['status']) // search is the top-bar's
    list.applyFilters({ status: { operator: 'in', value: ['live'] } })
    await vi.waitFor(() => expect(router.currentRoute.value.query['f[status][value][]']).toEqual(['live']))
    expect(router.currentRoute.value.query.page).toBeUndefined()
    expect(router.currentRoute.value.query.tab).toBe('x')
    await nextTick()
    await vi.waitFor(() => expect(fetcher).toHaveBeenCalledTimes(2))
    expect(list.activeCount.value).toBe(1)
  })

  it('reset clears the search and every filter in one URL change, keeping other params', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/forms', component: { render: () => null } }] })
    await router.push('/forms?tab=x&page=3&search=ar&f[status][operator]=in&f[status][value][]=live')
    const list = mountList(router, '/forms/list', { fetcher: vi.fn().mockResolvedValue({ data: [], meta: {} }) })
    const replace = vi.spyOn(router, 'replace')
    await list.reset()
    expect(replace).toHaveBeenCalledTimes(1)
    expect(router.currentRoute.value.query).toEqual({ tab: 'x' })
    expect(list.search.value).toBe('')
    expect(list.activeCount.value).toBe(0)
  })
})

describe('scoped lists', () => {
  const router = () => createRouter({ history: createMemoryHistory(), routes: [{ path: '/locations/:id', component: { render: () => null } }] })
  const fields = [{ key: 'search', label: 'Search', type: 'text' }, { key: 'location_id', label: 'Location', type: 'select_paginated' }, { key: 'from', label: 'Assigned', type: 'select' }]

  it('sends the scope with every request, never in the URL, chips, count or the Filters dialog', async () => {
    const r = router()
    await r.push('/locations/7?tab=users&search=parent&q=ami&f[location_id][operator]=in&f[location_id][value][]=99&f[from][operator]=in&f[from][value][]=here')
    const fetcher = vi.fn().mockResolvedValue({ data: [], meta: {}, filterFields: fields })
    const parent = ref(7)
    const list = mountList(r, '/users/list', { fetcher, scope: () => ({ location_id: parent.value }) })
    await vi.waitFor(() => expect(fetcher).toHaveBeenCalled())
    const req = fetcher.mock.calls[0][1]
    expect(req.filters.location_id).toEqual({ operator: 'eq', value: 7 }) // the URL cannot widen the scope
    expect(req.filters.from).toEqual({ operator: 'in', value: ['here'] })
    expect(req.filters.search).toEqual({ operator: 'contains', value: 'ami' }) // its own ?q=, not the top bar's ?search=
    expect(list.searchParam).toBe('q')
    expect(list.scoped.value).toBe(true)
    await vi.waitFor(() => expect(list.fields.value.map((f) => f.key)).toEqual(['from']))
    expect(Object.keys(list.filters.value)).toEqual(['from'])
    expect(list.activeCount.value).toBe(1)

    await list.setSearch('rehema')
    expect(r.currentRoute.value.query.q).toBe('rehema')
    expect(r.currentRoute.value.query.search).toBe('parent')
    list.clearAll()
    await vi.waitFor(() => expect(r.currentRoute.value.query['f[from][operator]']).toBeUndefined())

    const calls = fetcher.mock.calls.length
    parent.value = 8 // another parent: the list reloads with the new scope
    await vi.waitFor(() => expect(fetcher.mock.calls.length).toBeGreaterThan(calls))
    expect(fetcher.mock.calls.at(-1)![1].filters.location_id).toEqual({ operator: 'eq', value: 8 })
  })

  it('a list scope is `in`, a full filter passes through', () => {
    const s = { page: 1, perPage: 10, sort: 'name', order: 'asc' as const, search: '', filters: {} }
    expect(toListRequest(s, { status: ['waiting', 'held'] }).filters).toEqual({ status: { operator: 'in', value: ['waiting', 'held'] } })
    expect(toListRequest(s, { loc: { operator: 'in', value: [3], below: true } }).filters).toEqual({ loc: { operator: 'in', value: [3], below: true } })
  })

  it('a page list can keep its search in ?q= too (page-level tabs)', () => {
    const withQ = { ...D, searchParam: 'q' }
    expect(buildListQuery({ page: 1, perPage: 10, sort: 'name', order: 'asc', search: 'x', filters: {} }, { search: 'top', q: 'old' }, withQ)).toEqual({ search: 'top', q: 'x' })
    expect(parseListQuery({ q: 'x', search: 'top' }, withQ).search).toBe('x')
  })
})

describe('useTabQuery (a tab change is a history entry)', () => {
  it('pushes the new tab and drops the old tab list state, keeping other params', async () => {
    const r = createRouter({ history: createMemoryHistory(), routes: [{ path: '/locations/:id', component: { render: () => null } }] })
    await r.push('/locations/7?tab=users&back=/locations&q=ami&page=2&sort=since&order=desc&f[from][operator]=in&f[from][value][]=here')
    const tab = withSetup(r, () => useTabQuery(['overview', 'details', 'users']))
    const push = vi.spyOn(r, 'push')
    const replace = vi.spyOn(r, 'replace')
    expect(tab.value).toBe('users')
    tab.value = 'details'
    await vi.waitFor(() => expect(r.currentRoute.value.query).toEqual({ back: '/locations', tab: 'details' }))
    expect(push).toHaveBeenCalledTimes(1)
    expect(replace).not.toHaveBeenCalled()
    tab.value = 'overview'
    await vi.waitFor(() => expect(r.currentRoute.value.query).toEqual({ back: '/locations' }))
    tab.value = 'overview' // same tab: no new entry
    expect(push).toHaveBeenCalledTimes(2)
  })
})

describe('default list fetcher', () => {
  afterEach(() => vi.unstubAllGlobals())

  const answer = (body: unknown) => {
    const fetchMock = vi.fn(async () => new Response(JSON.stringify(body), { status: 200 }))
    vi.stubGlobal('fetch', fetchMock)
    return fetchMock
  }

  it('unwraps the { status, code, message, data: { data, meta, filterFields } } envelope and sends the list query', async () => {
    const fetchMock = answer({ status: true, code: 200, message: 'ok', data: { data: [{ uuid: 'u1' }], meta: { total: 1 }, filterFields: [{ key: 'search' }] } })

    const res = await defaultListFetcher('/users/list', { filters: { main_role: { operator: 'in', value: ['admin'] } }, params: { page: 1 } }, new AbortController().signal)

    expect(res.data).toEqual([{ uuid: 'u1' }])
    expect(res.meta?.total).toBe(1)
    expect(res.filterFields?.[0].key).toBe('search')
    const url = decodeURIComponent((fetchMock.mock.calls[0] as unknown as [string])[0])
    expect(url).toContain('filters[main_role][operator]=in')
    expect(url).toContain('filters[main_role][value][]=admin')
  })

  it('still accepts an already unwrapped list', async () => {
    answer({ data: [{ id: 1 }, { id: 2 }], meta: { total: 2 } })
    const res = await defaultListFetcher('/forms/list', {}, new AbortController().signal)
    expect(res.data).toHaveLength(2)
    expect(res.meta?.total).toBe(2)
  })

  it('is what useListQuery uses when a page passes no fetcher', async () => {
    answer({ status: true, code: 200, data: { data: [{ id: 1 }], meta: { total: 1 } } })
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/m', component: { render: () => null } }] })
    await router.push('/m')
    const list = mountList(router, '/media/list')
    await vi.waitFor(() => expect(list.rows.value).toHaveLength(1))
    expect(list.meta.value.total).toBe(1)
  })
})

describe('filter operators', () => {
  it('commits only filled filters and blocks a half-open between', () => {
    expect(cleanFilters({ a: { operator: 'contains', value: '' }, b: { operator: 'null', value: 'x' }, c: { operator: 'in', value: [] }, d: { operator: 'between', value: ['1', '5'] } })).toEqual({ b: { operator: 'null', value: '' }, d: { operator: 'between', value: ['1', '5'] } })
    expect(canApply({ d: { operator: 'between', value: ['1', ''] } })).toBe(false)
  })

  it('matches values client-side', () => {
    expect(matchOne(40, { operator: 'gt', value: '12' })).toBe(true)
    expect(matchOne('Bravo', { operator: 'begins', value: 'br' })).toBe(true)
    expect(matchOne('b', { operator: 'in', value: ['a', 'b'] })).toBe(true)
    expect(matchOne('', { operator: 'null', value: '' })).toBe(true)
  })
})
