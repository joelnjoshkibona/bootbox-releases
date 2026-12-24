import { afterEach, describe, expect, it, vi } from 'vitest'

/*
 * In the app every read gets a fresh address (`_=<time>`, past the web view's cache). A path that carries its own query
 * (`/approvals/gate?action=…`) keeps it: the fresh part joins with `&`. Found on the emulator: the gate was asked for
 * `subject_id=<uuid>?_=…` and answered 404, so every action that may need approval failed in the app.
 */
vi.mock('@/app/lib/native', async (original) => ({ ...(await original<object>()), IS_APP: true }))

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('a read in the app', () => {
  it('joins its fresh part to a query the path already has', async () => {
    const urls: string[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      urls.push(url)
      return new Response(JSON.stringify({ status: 200, data: {} }), { status: 200, headers: { 'Content-Type': 'application/json' } })
    }))
    const { api } = await import('@/app/lib/api')
    await api('/approvals/gate?action=Tasks.close&subject_id=abc')
    await api('/tasks/list', { query: { page: 2 } })
    expect(urls[0]).toMatch(/\/approvals\/gate\?action=Tasks\.close&subject_id=abc&_=\d+$/)
    expect(urls[1]).toMatch(/\/tasks\/list\?page=2&_=\d+$/)

    const { local } = await import('@/app/data/local')
    await local('/tasks?view=all')
    expect(urls[2]).toMatch(/\/api\/local\/tasks\?view=all&_=\d+$/)
  })
})
