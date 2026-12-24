import { beforeEach, describe, expect, it, vi } from 'vitest'

/** what waits, grouped per module; Download a fresh copy sends first, never forgets without signal or unsent changes. */
const calls: string[] = []
let state: Record<string, unknown> = {}
const outbox: unknown[][] = []
let offline = false

vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), apiContext: { token: 't', organization: 'kilima-retail', locationId: null } }))
vi.mock('@/app/data', () => ({ DATA_MODE: 'sync', dataHooks: { onLocalWrite: null } }))
vi.mock('@/app/backend', () => ({
  has: () => true,
  backend: () => ({
    syncPush: async () => {
      if (offline) throw new Error('no signal')
      return { results: [] }
    },
    syncChanges: async () => {
      if (offline) throw new Error('no signal')
      calls.push('pull')
      return { changes: [], cursor: 'c', has_more: false }
    },
  }),
}))
vi.mock('@/app/data/local', () => ({
  local: async (path: string, init: { method?: string } = {}) => {
    calls.push(`${init.method ?? 'GET'} ${path}`)
    if (path === '/sync/state') return state
    if (path === '/sync/outbox') return { changes: outbox.shift() ?? [], cursor: null }
    if (path === '/sync/results') return { done: 1, conflict: 0, refused: 0 }
    return null
  },
}))
const connection = { lost: false }
vi.mock('@/app/lib/connection', () => ({ connection }))

const item = (module: string, ulid: string) => ({ ulid, module, op: 'create', id: ulid, status: 'waiting', title: ulid, reason: null, created_at: '2026-11-20 08:00:00', mine: null, theirs: null })
const phone = (waiting: unknown[]) => ({ mode: 'sync', last_synced_at: null, last_backup_at: null, first_sync_done: true, waiting, conflicts: [], refused: [], kept: [] })

beforeEach(() => {
  calls.length = 0
  outbox.length = 0
  offline = false
  connection.lost = false
  state = phone([])
})

describe('Download a fresh copy', () => {
  it('sends what waits, then forgets the phone copy and syncs it again', async () => {
    const { freshCopy } = await import('../../src/app/sync/sync')
    outbox.push([{ key: 'k1' }])
    expect(await freshCopy()).toBe('done')
    const forget = calls.indexOf('POST /sync/forget')
    expect(calls.indexOf('POST /sync/results')).toBeLessThan(forget)
    expect(calls.lastIndexOf('pull')).toBeGreaterThan(forget)
  })

  it('keeps everything when changes are still unsent after Sync now', async () => {
    const { freshCopy } = await import('../../src/app/sync/sync')
    state = phone([item('Tasks', 'x')])
    expect(await freshCopy()).toBe('unsent')
    expect(calls).not.toContain('POST /sync/forget')
  })

  it('throws away what waits only when asked, and never without signal', async () => {
    const { freshCopy } = await import('../../src/app/sync/sync')
    state = phone([item('Tasks', 'x')])
    connection.lost = true
    expect(await freshCopy(true)).toBe('offline')
    expect(calls).toEqual([])
    connection.lost = false
    expect(await freshCopy(true)).toBe('done')
    expect(calls[0]).toBe('POST /sync/forget')
  })
})
