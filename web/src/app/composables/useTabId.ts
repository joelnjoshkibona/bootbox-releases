/**
 * One id per browser tab (one session per tab). It lives in sessionStorage, so a reload keeps it and a new tab
 * gets its own; it travels as `tab_id` on verify and `X-Tab-Id` on attempt calls. Where storage is blocked the id lasts
 * for this page load only.
 *
 * `createTabLock` is the browser-side half of the single-tab rule: tabs of the same browser tell each other about an
 * attempt over a BroadcastChannel, so a second tab learns at once (before any request) that the attempt is open
 * elsewhere, and the first tab learns the moment another tab takes over. The server stays the authority (heartbeat
 * answers 409 second_tab); without BroadcastChannel the lock does nothing and the server rule still holds.
 */
const KEY = 'bootbox.tab'

function newId(): string {
  const c = globalThis.crypto
  if (c?.randomUUID) return c.randomUUID()
  return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`
}

let memoryId: string | null = null

/** This tab's id, created on first use. */
export function getTabId(): string {
  try {
    const stored = sessionStorage.getItem(KEY)
    if (stored) return stored
    const id = newId()
    sessionStorage.setItem(KEY, id)
    return id
  } catch {
    return (memoryId ??= newId())
  }
}

/** A fresh id for this tab (a duplicated tab copies sessionStorage, so it can end up sharing its source's id). */
export function resetTabId(): string {
  const id = newId()
  memoryId = id
  try {
    sessionStorage.setItem(KEY, id)
  } catch {
    /* storage blocked: memory only */
  }
  return id
}

export function useTabId() {
  return { tabId: getTabId(), resetTabId }
}

/* ------------------------------------------------------------------ single-tab lock */

type LockMessage = { type: 'ping' | 'pong' | 'claim'; from: string }

export interface ChannelLike {
  postMessage(message: unknown): void
  onmessage: ((e: { data: unknown }) => void) | null
  close(): void
}

export interface TabLockOptions {
  /** Test seam; defaults to BroadcastChannel when the browser has it. */
  channelFactory?: ((name: string) => ChannelLike) | null
  /** How long `isHeldElsewhere` waits for an answer. */
  pingTimeoutMs?: number
}

export interface TabLock {
  /** False when the browser has no BroadcastChannel; every method is then a harmless no-op. */
  supported: boolean
  /** Marks this page as the one running the attempt, tells every other page to stop, and answers their pings. */
  claim(): void
  /** Resolves true when another page of this browser currently holds the attempt. */
  isHeldElsewhere(): Promise<boolean>
  /** Called when another page claims the attempt after this one did. Returns an unsubscribe function. */
  onSuperseded(cb: () => void): () => void
  /** Stops holding (the attempt ended) without closing the channel. */
  release(): void
  close(): void
}

/**
 * `name` identifies the attempt (for example `bootbox-lock-${uuid}`). Messages carry a per-page instance id rather than
 * the tab id, so two pages that share a tab id (a duplicated tab) still see each other.
 */
export function createTabLock(name: string, options: TabLockOptions = {}): TabLock {
  const factory = options.channelFactory === undefined ? (typeof BroadcastChannel !== 'undefined' ? (n: string) => new BroadcastChannel(n) as unknown as ChannelLike : null) : options.channelFactory
  if (!factory) {
    return { supported: false, claim() {}, isHeldElsewhere: async () => false, onSuperseded: () => () => {}, release() {}, close() {} }
  }

  const self = newId()
  const channel = factory(name)
  const superseded = new Set<() => void>()
  const waiting = new Set<() => void>()
  let holding = false

  channel.onmessage = (e) => {
    const m = e.data as LockMessage
    if (!m || m.from === self) return
    if (m.type === 'ping' && holding) channel.postMessage({ type: 'pong', from: self } satisfies LockMessage)
    else if (m.type === 'pong') waiting.forEach((w) => w())
    else if (m.type === 'claim' && holding) {
      holding = false
      superseded.forEach((cb) => cb())
    }
  }

  return {
    supported: true,
    claim() {
      holding = true
      channel.postMessage({ type: 'claim', from: self } satisfies LockMessage)
    },
    isHeldElsewhere() {
      return new Promise<boolean>((resolve) => {
        const answered = () => finish(true)
        const timer = setTimeout(() => finish(false), options.pingTimeoutMs ?? 200)
        function finish(v: boolean) {
          clearTimeout(timer)
          waiting.delete(answered)
          resolve(v)
        }
        waiting.add(answered)
        channel.postMessage({ type: 'ping', from: self } satisfies LockMessage)
      })
    },
    onSuperseded(cb) {
      superseded.add(cb)
      return () => superseded.delete(cb)
    },
    release() {
      holding = false
    },
    close() {
      holding = false
      superseded.clear()
      channel.onmessage = null
      channel.close()
    },
  }
}
