import { apiContext } from '@/app/lib/api'
import { backend, has } from '@/app/backend'
import { reactive } from 'vue'
import { DATA_MODE, dataHooks } from '@/app/data'
import { local } from '@/app/data/local'
import { connection } from '@/app/lib/connection'
import { announceSynced, type ChangeKind } from '@/app/dialogs/changes'

/**
 * Sync mode: the app sends the phone's queued changes and brings the server's back. The phone's store decides what
 * happens to each record (app/Local/SyncQueue.php); this only carries the messages, with the user's sign-in:
 *
 *   1. push   the outbox (oldest first) → POST /sync/push → the answers back to the phone (done, conflict, refused);
 *   2. pull   GET /sync/changes?since=<cursor> → to the phone, page after page until has_more is false.
 *
 * It runs when the app opens, when the signal comes back, every 5 minutes while the app is open, soon after a change is
 * made, and on Sync now. One runs at a time; a run without signal stops quietly and the next one carries on.
 *
 * What the sync puts in the phone's copy is announced (app/dialogs/changes.ts), so open lists, record pages and pickers
 * show it without a refresh: the server's copy of each change sent, and each record the pull brought (created, updated or
 * deleted, as the phone's store took it).
 */
export interface QueueItem {
  ulid: string
  module: string
  op: 'create' | 'edit' | 'delete' | 'action' | 'attach' // an action; attach: a record's file, sent after it
  id: string
  status: 'waiting' | 'conflict' | 'refused'
  title: string
  reason: string | null
  created_at: string
  mine: Record<string, unknown> | null
  theirs: Record<string, unknown> | null
}
export interface PhoneState {
  mode: string
  last_synced_at: string | null
  last_backup_at: string | null
  first_sync_done: boolean
  waiting: QueueItem[]
  conflicts: QueueItem[]
  refused: QueueItem[]
  kept: { module: string; records: number }[]
}

export const syncState = reactive({
  loaded: false,
  running: false,
  /** The first sync after signing in: how many records have come so far (null when not in one). */
  firstSync: null as number | null,
  /** What the last run did, for the toast after Sync now. */
  last: null as null | { sent: number; came: number; conflicts: number; refused: number; offline: boolean },
  phone: { mode: DATA_MODE, last_synced_at: null, last_backup_at: null, first_sync_done: false, waiting: [], conflicts: [], refused: [], kept: [] } as PhoneState,
})

export async function refreshState(): Promise<PhoneState> {
  syncState.phone = await local<PhoneState>('/sync/state')
  syncState.loaded = true
  return syncState.phone
}

let running: Promise<void> | null = null

/** One run (or the one already running). Resolves when it is over; never throws (no signal is not an error here). */
export function runSync(): Promise<void> {
  // a backend without sync has nothing to send to; the build then works connected
  if (DATA_MODE !== 'sync' || !has('sync') || !apiContext.token || !apiContext.organization) return Promise.resolve()
  running ??= (async () => {
    syncState.running = true
    const did = { sent: 0, came: 0, conflicts: 0, refused: 0, offline: false }
    try {
      const before = await refreshState().catch(() => null)
      if (before && !before.first_sync_done) syncState.firstSync = 0
      // 1. push, in batches, until nothing more can go
      for (;;) {
        const { changes } = await local<{ changes: { key: string; module: string; op: string; id: string }[] }>('/sync/outbox')
        if (!changes.length) break
        const res = await backend().syncPush(changes)
        const counted = await local<{ done: number; conflict: number; refused: number }>('/sync/results', { method: 'POST', body: { results: res.results } })
        // the server's copy of what was sent replaced the phone's (its id, its totals)
        const done = new Set((res.results as { key?: string; status?: string }[]).filter((r) => r.status === 'done').map((r) => r.key))
        announceSynced(changes.filter((c) => done.has(c.key) && c.op !== 'delete').map((c) => ({ module: c.module, id: c.id, change: 'updated' as ChangeKind })), false)
        did.sent += counted.done
        did.conflicts += counted.conflict
        did.refused += counted.refused
        if (counted.done + counted.conflict + counted.refused === 0) break // nothing was answered; a conflict or a refusal waits for the user, and the rest goes on
      }
      // 2. pull, page after page, from where the phone stopped (so a first sync carries on after the signal drops)
      for (;;) {
        const { cursor } = await local<{ cursor: string | null }>('/sync/outbox')
        const res = await backend().syncChanges(cursor)
        const took = await local<{ heard?: { module: string; id: string; change: ChangeKind }[] }>('/sync/changes', { method: 'POST', body: { changes: res.changes, cursor: res.cursor } })
        announceSynced(took?.heard ?? [])
        did.came += res.changes.length
        if (syncState.firstSync !== null) syncState.firstSync = did.came
        if (!res.has_more) break
      }
    } catch {
      did.offline = true
    } finally {
      syncState.firstSync = null
      syncState.last = did
      await refreshState().catch(() => undefined)
      syncState.running = false
      running = null
    }
  })()
  return running
}

/** A conflict or a refused change, decided by the user; a decision that sends something runs a sync. */
export async function decide(ulid: string, choice: 'keep-mine' | 'use-theirs' | 'retry' | 'discard'): Promise<void> {
  syncState.phone = await local<PhoneState>(`/sync/queue/${ulid}/${choice}`, { method: 'POST' })
  if (choice === 'keep-mine' || choice === 'retry') await runSync()
}

/** Signing out in sync mode: the phone's copy and its queue go (the next user syncs their own). */
export async function forgetPhoneCopy(): Promise<void> {
  if (DATA_MODE !== 'sync') return
  await local('/sync/forget', { method: 'POST' }).catch(() => undefined)
  syncState.loaded = false
}

/** what waits to be sent, one group per module in the order they were made, each with its changes. */
export function waitingByModule(items: QueueItem[]): { module: string; items: QueueItem[] }[] {
  const groups = new Map<string, QueueItem[]>()
  for (const q of items) groups.set(q.module, [...(groups.get(q.module) ?? []), q])
  return [...groups].map(([module, list]) => ({ module, items: list }))
}

/**
 * Download a fresh copy. What the phone keeps (records, reference data, cursors) goes and the first sync runs
 * again. Unless `discardWaiting`, what waits is sent first, and the copy is refreshed only when nothing is left waiting,
 * in conflict or refused ('unsent'); without signal nothing is forgotten ('offline').
 */
export async function freshCopy(discardWaiting = false): Promise<'done' | 'unsent' | 'offline'> {
  if (connection.lost) return 'offline' // never forget the phone's copy without a way to fetch a new one
  if (!discardWaiting) {
    await runSync()
    if (syncState.last?.offline) return 'offline'
    if (unsentCount() > 0) return 'unsent'
  }
  await local('/sync/forget', { method: 'POST' })
  await runSync()
  return syncState.last?.offline ? 'offline' : 'done'
}

/** How many changes would be lost by signing out now. */
export function unsentCount(): number {
  return syncState.phone.waiting.length + syncState.phone.conflicts.length + syncState.phone.refused.length
}

const EVERY_MS = 5 * 60_000
const AFTER_WRITE_MS = 1_500
let started = false
let soon: ReturnType<typeof setTimeout> | undefined

/** Starts the rhythm once, after signing in and entering the organization (PhoneShell). */
export function startSyncing(): void {
  if (DATA_MODE !== 'sync' || !has('sync') || started) return
  started = true
  dataHooks.onLocalWrite = () => {
    void refreshState().catch(() => undefined)
    clearTimeout(soon)
    soon = setTimeout(() => void runSync(), AFTER_WRITE_MS)
  }
  window.addEventListener('online', () => void runSync())
  setInterval(() => void runSync(), EVERY_MS)
  void runSync()
}
