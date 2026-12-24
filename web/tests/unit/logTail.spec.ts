import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope } from 'vue'
import { useLogStream } from '@/components/app/log-tail'
import { apiContext } from '@/app/lib/api'

describe('useLogStream', () => {
  const enc = new TextEncoder()

  /** A fetch whose body the test feeds by hand. */
  function fakeStream(status = 200) {
    let ctl!: ReadableStreamDefaultController<Uint8Array>
    const body = new ReadableStream<Uint8Array>({ start: (c) => (ctl = c) })
    let signal: AbortSignal | undefined
    const fetchMock = vi.fn((_url: string, init?: RequestInit) => {
      signal = init?.signal ?? undefined
      signal?.addEventListener('abort', () => { try { ctl.error(new DOMException('aborted', 'AbortError')) } catch { /* already closed */ } })
      return Promise.resolve(new Response(status === 200 ? body : null, { status }))
    })
    vi.stubGlobal('fetch', fetchMock)
    return {
      fetchMock,
      send: (text: string) => ctl.enqueue(enc.encode(text)),
      close: () => ctl.close(),
      fail: () => ctl.error(new Error('network')),
      aborted: () => signal?.aborted,
      headers: () => fetchMock.mock.calls[0][1]?.headers as Record<string, string>,
    }
  }
  const chunk = (s: string) => `data: ${JSON.stringify({ chunk: s })}\n\n`
  const tick = async () => { await flushPromises(); await new Promise((r) => setTimeout(r, 0)); await flushPromises() }

  beforeEach(() => {
    apiContext.token = 'tok'
    apiContext.organization = 'kilima'
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    apiContext.token = null
    apiContext.organization = null
  })

  it('sends the auth headers and goes live', async () => {
    const s = fakeStream()
    const scope = effectScope()
    const log = scope.run(() => useLogStream('/logs/stream'))!
    expect(log.status.value).toBe('connecting')
    await tick()
    expect(log.status.value).toBe('live')
    expect(s.fetchMock.mock.calls[0][0]).toMatch(/\/logs\/stream$/)
    expect(s.headers()).toMatchObject({ Authorization: 'Bearer tok', 'X-Organization': 'kilima', Accept: 'text/event-stream' })
    scope.stop()
  })

  it('splits chunks into lines, holds a partial line and ignores heartbeats', async () => {
    const s = fakeStream()
    const scope = effectScope()
    const log = scope.run(() => useLogStream('/logs/stream'))!
    await tick()
    s.send(': heartbeat\n\n')
    s.send(chunk('first\nsec'))
    await tick()
    expect(log.lines.value).toEqual(['first'])
    s.send('data: {"chunk":"ond\\nthi')
    s.send('rd\\n"}\n\n')
    await tick()
    expect(log.lines.value).toEqual(['first', 'second', 'third'])
    scope.stop()
  })

  it('shows the unfinished last line and says ended when the server closes', async () => {
    const s = fakeStream()
    const scope = effectScope()
    const log = scope.run(() => useLogStream('/logs/stream'))!
    await tick()
    s.send(chunk('a\nb'))
    await tick()
    s.close()
    await tick()
    expect(log.lines.value).toEqual(['a', 'b'])
    expect(log.status.value).toBe('ended')
    scope.stop()
  })

  it('pause keeps the connection and buffers; resume shows the buffer; maxLines caps', async () => {
    const s = fakeStream()
    const scope = effectScope()
    const log = scope.run(() => useLogStream('/logs/stream', { maxLines: 3 }))!
    await tick()
    s.send(chunk('1\n'))
    await tick()
    log.pause()
    expect(log.status.value).toBe('paused')
    s.send(chunk('2\n3\n4\n5\n'))
    await tick()
    expect(log.lines.value).toEqual(['1'])
    expect(s.aborted()).toBe(false)
    log.resume()
    expect(log.status.value).toBe('live')
    expect(log.lines.value).toEqual(['3', '4', '5'])
    log.clear()
    expect(log.lines.value).toEqual([])
    scope.stop()
  })

  it('stop aborts the request and ends; disposing the scope aborts too', async () => {
    const s = fakeStream()
    const scope = effectScope()
    const log = scope.run(() => useLogStream('/logs/stream'))!
    await tick()
    log.stop()
    expect(s.aborted()).toBe(true)
    expect(log.status.value).toBe('ended')

    const s2 = fakeStream()
    const scope2 = effectScope()
    scope2.run(() => useLogStream('/logs/stream'))
    await tick()
    scope2.stop()
    expect(s2.aborted()).toBe(true)
    scope.stop()
  })

  it('reports error for a failed response and reconnect tries again', async () => {
    fakeStream(500)
    const scope = effectScope()
    const log = scope.run(() => useLogStream('/logs/stream'))!
    await tick()
    expect(log.status.value).toBe('error')

    const ok = fakeStream()
    log.reconnect()
    await tick()
    expect(log.status.value).toBe('live')
    ok.send(chunk('hello\n'))
    await tick()
    expect(log.lines.value).toEqual(['hello'])
    scope.stop()
  })

  it('reports error when the connection drops', async () => {
    const s = fakeStream()
    const scope = effectScope()
    const log = scope.run(() => useLogStream('/logs/stream'))!
    await tick()
    s.send(chunk('x\n'))
    await tick()
    s.fail()
    await tick()
    expect(log.lines.value).toEqual(['x'])
    expect(log.status.value).toBe('error')
    scope.stop()
  })
})
