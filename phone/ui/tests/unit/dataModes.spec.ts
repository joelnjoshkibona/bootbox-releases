import { beforeEach, describe, expect, it, vi, type Mock } from 'vitest'

/** the same five calls in every data mode; on the phone they reach /api/local, in sync mode a run carries the queue. */
const api = vi.fn()
vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: (...a: unknown[]) => api(...a), apiContext: { token: 't', organization: 'kilima-retail', locationId: null } }))

const calls: { url: string; method: string; body: unknown }[] = []
let answers: Record<string, unknown> = {}
beforeEach(() => {
  calls.length = 0
  api.mockReset()
  answers = {}
  vi.stubGlobal('fetch', vi.fn(async (url: string, init: RequestInit = {}) => {
    const path = new URL(url, 'http://phone').pathname
    calls.push({ url: path, method: init.method ?? 'GET', body: typeof init.body === 'string' ? JSON.parse(init.body) : init.body })
    return new Response(JSON.stringify({ status: true, data: answers[path] ?? null }), { status: 200 })
  }))
})

describe('the data layer per mode', () => {
  it('connected goes to the API; phone and sync go to the phone store', async () => {
    const { layerFor } = await import('../../src/app/data')
    api.mockResolvedValue({ data: { data: [], meta: {} } })
    await layerFor('connected').list('PriceLists', { params: { page: 2 } })
    expect(api).toHaveBeenCalledWith('/price-lists/list', expect.objectContaining({ query: { params: { page: 2 } } }))

    await layerFor('phone').save('Tasks', { name: 'A' })
    await layerFor('phone').remove('Tasks', 'x/1')
    expect(calls.map((c) => `${c.method} ${c.url}`)).toEqual(['POST /api/local/Tasks/save', 'DELETE /api/local/Tasks/x%2F1/delete'])
    expect(calls[0].body).toEqual({ record: { name: 'A' } })
  })

  it('modules that need the server are left out on the phone', async () => {
    const { loadModules, defineModule } = await import('../../src/app/modules')
    const found = { a: { default: defineModule({ key: 'Approvals', modes: ['connected', 'sync'] }) }, b: { default: defineModule({ key: 'Tasks' }) } }
    expect(loadModules(found, 'phone').map((m) => m.key)).toEqual(['Tasks'])
    expect(loadModules(found, 'sync').map((m) => m.key)).toEqual(['Approvals', 'Tasks'])
  })
})

describe('a sync run', () => {
  it('pushes the outbox, hands back the answers, then pulls until there is no more', async () => {
    vi.stubEnv('VITE_DATA_MODE', 'sync')
    vi.resetModules()
    const { runSync, syncState } = await import('../../src/app/sync/sync')
    const change = { key: 'k1', module: 'Tasks', op: 'create', id: 'u1', record: { name: 'A' }, version: null }
    let outboxes = [{ changes: [change], cursor: null }, { changes: [], cursor: null }, { changes: [], cursor: null }, { changes: [], cursor: 'c1' }]
    const fetchMock = fetch as unknown as Mock<(url: string, init?: RequestInit) => Promise<Response>>
    const base = fetchMock.getMockImplementation()!
    fetchMock.mockImplementation(async (url: string, init?: RequestInit) => {
      if (url.includes('/sync/outbox')) answers['/api/local/sync/outbox'] = outboxes.shift()
      if (url.includes('/sync/results')) answers['/api/local/sync/results'] = { done: 1, conflict: 0, refused: 0 }
      if (url.includes('/sync/state')) answers['/api/local/sync/state'] = { first_sync_done: true, waiting: [], conflicts: [], refused: [], kept: [] }
      return base(url, init)
    })
    api.mockImplementation(async (path: string, o: { query?: { since?: string } }) => {
      if (path === '/sync/push') return { data: { results: [{ key: 'k1', status: 'done' }] } }
      return o.query?.since ? { data: { changes: [{ id: 2 }], cursor: 'c2', has_more: false } } : { data: { changes: [{ id: 1 }], cursor: 'c1', has_more: true } }
    })

    await runSync()
    expect(api.mock.calls.map((c) => c[0])).toEqual(['/sync/push', '/sync/changes', '/sync/changes'])
    expect(api.mock.calls[2][1]).toMatchObject({ query: { since: 'c1' } })
    expect(calls.filter((c) => c.url === '/api/local/sync/changes').map((c) => (c.body as { cursor: string }).cursor)).toEqual(['c1', 'c2'])
    expect(syncState.last).toEqual({ sent: 1, came: 2, conflicts: 0, refused: 0, offline: false })
    outboxes = []
    vi.unstubAllEnvs()
  })
})

describe('module places in the frame', () => {
  it('the bottom bar and the round + are what the modules declare', async () => {
    const { collectTabs, collectQuickAdds, defineModule } = await import('../../src/app/modules')
    const mods = [
      defineModule({ key: 'A', tabs: [{ key: 'a', title: 'a.title', icon: 'X', path: '/a', order: 60 }], quickAdd: [{ key: 'a', title: 'a.new', icon: 'Plus', path: '/a' }] }),
      defineModule({ key: 'B', tabs: [{ key: 'b', title: 'b.title', icon: 'X', path: '/b' }] }),
      defineModule({ key: 'C' }),
    ]
    expect(collectTabs(mods).map((t) => t.key)).toEqual(['b', 'a'])
    expect(collectQuickAdds(mods).map((q) => q.key)).toEqual(['a'])
  })
})
