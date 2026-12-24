import { API_URL, apiContext, apiHeaders, apiHooks } from '@/app/lib/api'
import { getCurrentScope, onScopeDispose, shallowRef } from 'vue'
import { createSseParser, splitChunk, type LogStatus } from '@/components/app/log-tail/logLines'

export interface LogStreamOptions {
  /** Lines kept (older ones drop off). Default 1000. */
  maxLines?: number
  /** Connect straight away. Default true; pass false and call reconnect() to start later. */
  autoStart?: boolean
}

/**
 * Tails a Server-Sent Events endpoint (`data: {"chunk":"..."}` events) with fetch + a ReadableStream, because
 * EventSource cannot send the bearer token. It sends the same auth / organization / location headers as api().
 *
 * - A chunk may end mid-line: the unfinished tail is held until its newline arrives (and flushed as a line when the stream ends).
 * - `: heartbeat` comments are ignored.
 * - pause() KEEPS the connection and stops showing new lines: they are buffered (capped at maxLines) and shown by resume(),
 *   so nothing is lost and the server keeps its single tail. Status is 'paused' meanwhile.
 * - The server closing the stream sets 'ended' (buffered lines are shown); a failed request or dropped connection sets 'error'.
 * - reconnect() drops the current connection and opens a new one; the lines already shown are kept.
 * - stop() aborts and sets 'ended'. The stream is also aborted when the calling component (effect scope) is disposed.
 */
export function useLogStream(path: string, options: LogStreamOptions = {}) {
  const maxLines = options.maxLines ?? 1000
  const lines = shallowRef<string[]>([])
  const status = shallowRef<LogStatus>('connecting')

  let ctrl: AbortController | null = null
  let paused = false
  let pending: string[] = []
  let partial = ''

  const cap = (all: string[]) => (all.length > maxLines ? all.slice(-maxLines) : all)

  function add(incoming: string[]) {
    if (!incoming.length) return
    if (paused) pending = cap(pending.concat(incoming))
    else lines.value = cap(lines.value.concat(incoming))
  }

  function flush() {
    if (pending.length) lines.value = cap(lines.value.concat(pending))
    pending = []
  }

  function onChunk(chunk: string) {
    const out = splitChunk(partial, chunk)
    partial = out.partial
    add(out.lines)
  }

  function onData(data: string) {
    let chunk: string
    try {
      const parsed = JSON.parse(data)
      chunk = typeof parsed === 'string' ? parsed : typeof parsed?.chunk === 'string' ? parsed.chunk : ''
    } catch {
      chunk = data.endsWith('\n') ? data : `${data}\n`
    }
    if (chunk) onChunk(chunk)
  }

  async function connect() {
    ctrl?.abort()
    const mine = new AbortController()
    ctrl = mine
    partial = ''
    status.value = paused ? 'paused' : 'connecting'
    const active = () => ctrl === mine && !mine.signal.aborted

    try {
      const res = await fetch(`${API_URL}${path}`, { headers: apiHeaders('text/event-stream'), signal: mine.signal })
      if (!active()) return
      if (res.status === 401 && apiContext.token) apiHooks.onUnauthorized?.()
      if (!res.ok || !res.body) {
        status.value = 'error'
        return
      }
      if (!paused) status.value = 'live'

      const parser = createSseParser(onData)
      const decoder = new TextDecoder()
      const reader = res.body.getReader()
      for (;;) {
        const { done, value } = await reader.read()
        if (!active()) return
        if (done) break
        parser.push(decoder.decode(value, { stream: true }))
      }
      parser.push(decoder.decode())
      if (partial) {
        add([partial.endsWith('\r') ? partial.slice(0, -1) : partial])
        partial = ''
      }
      paused = false
      flush()
      status.value = 'ended'
    } catch {
      if (active()) status.value = 'error'
    }
  }

  function pause() {
    if (status.value !== 'live') return
    paused = true
    status.value = 'paused'
  }

  function resume() {
    if (!paused) return
    paused = false
    flush()
    status.value = 'live'
  }

  function clear() {
    lines.value = []
    pending = []
  }

  function reconnect() {
    paused = false
    pending = []
    void connect()
  }

  function stop() {
    const was = ctrl
    ctrl = null
    was?.abort()
    paused = false
    flush()
    status.value = 'ended'
  }

  if (getCurrentScope()) {
    onScopeDispose(() => {
      ctrl?.abort()
      ctrl = null
    })
  }
  if (options.autoStart !== false) void connect()
  else status.value = 'ended'

  return { lines, status, pause, resume, clear, reconnect, stop }
}
