import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { api } from '@/app/lib/api'
import { check, connection } from '@/app/lib/connection'
import { router } from '@/app/router'

const ok = () => new Response('{"data":[]}', { status: 200, headers: { 'Content-Type': 'application/json' } })
const offline = () => Promise.reject(new TypeError('Failed to fetch'))

/** a page that got no answer shows No connection; one that loaded keeps its figures under a banner. */
describe('the connection', () => {
  let net: 'up' | 'down'
  beforeEach(async () => {
    setActivePinia(createPinia())
    net = 'up'
    vi.stubGlobal('fetch', vi.fn(async () => (net === 'up' ? ok() : offline())))
    await api('/x') // back to a known state: answered
    Object.assign(connection, { pageLoaded: false, pageFailed: false })
  })
  afterEach(() => vi.unstubAllGlobals())

  it('shows No connection for a page that never got an answer', async () => {
    net = 'down'
    await expect(api('/tasks')).rejects.toThrow()
    expect(connection).toMatchObject({ lost: true, pageFailed: true })
  })

  it('keeps a page that loaded, under the banner', async () => {
    await api('/tasks')
    net = 'down'
    await expect(api('/tasks/summary')).rejects.toThrow()
    expect(connection).toMatchObject({ lost: true, pageFailed: false })
  })

  it('opens the page again when the connection is back', async () => {
    net = 'down'
    await expect(api('/tasks')).rejects.toThrow()
    const before = connection.reloads
    net = 'up'
    await check()
    expect(connection).toMatchObject({ lost: false, pageFailed: false })
    expect(connection.reloads).toBe(before + 1)
  })

  it('counts any answer, even an error, as connected', async () => {
    net = 'down'
    await expect(api('/tasks')).rejects.toThrow()
    vi.stubGlobal('fetch', vi.fn(async () => new Response('{"message":"Server Error"}', { status: 500 })))
    await expect(api('/tasks')).rejects.toThrow()
    expect(connection.lost).toBe(false)
  })

  it('ignores a request the app canceled itself', async () => {
    const c = new AbortController()
    vi.stubGlobal('fetch', vi.fn(async () => { c.abort(); throw new DOMException('aborted', 'AbortError') }))
    await expect(api('/tasks', { signal: c.signal })).rejects.toThrow()
    expect(connection).toMatchObject({ lost: false, pageFailed: false })
  })

  it('starts each new page fresh, but not a filter change on the same page', async () => {
    await router.push('/login')
    await api('/x')
    expect(connection.pageLoaded).toBe(true)
    await router.push('/login?redirect=%2Fx')
    expect(connection.pageLoaded).toBe(true)
    await router.push('/login/forgot')
    expect(connection.pageLoaded).toBe(false)
  })
})
