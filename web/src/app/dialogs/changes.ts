import { getCurrentScope, onScopeDispose } from 'vue'

/*
 * One signal for every change, so what is open refreshes by itself after something on top saved:
 *
 *   announceChange({ module: 'Tasks', id: uuid, change: 'created' | 'updated' | 'deleted', by? })
 *   const stop = onChange('Tasks', (c) => …)      // stopped by itself when the component that listens goes
 *
 * Every write that goes through api() to a module's own path announces itself (POST /tasks/create is Tasks created,
 * PUT /tasks/<uuid>/edit Tasks updated, DELETE /tasks/<uuid>/delete Tasks deleted, an action or a batch Tasks updated),
 * so a module's forms, actions and deletes need no code of their own. A save that reaches the record another way (a
 * restore from the trash, an approval decided) announces it itself.
 *
 * Open lists (useListQuery), record pages and the record dialogs they draw (CoreModulePage) and pickers (ApiSelect)
 * listen and refresh quietly; the sidebar's counts follow. A module that belongs to another names it
 * (`refreshes: ['Tasks']` in defineModule; a child tab says it too): a change to it is announced to the parent as well.
 * `by` is the form that saved, when it was opened from a picker: only that picker picks the new record.
 * Other tabs of the app hear every change too (BroadcastChannel), for the same user and organization only.
 */
export type ChangeKind = 'created' | 'updated' | 'deleted'

export interface Change {
  /** The module's key ('Tasks'). */
  module: string
  /** The record's uuid (or id); null when the change is to several, or to records the module belongs to. */
  id: string | number | null
  change: ChangeKind
  /** The form that saved, when it was opened from a picker (openForm's after: 'pick'). */
  by?: number | null
  /** What the save answered, when the announcer has it. */
  record?: Record<string, unknown> | null
  /** Announced to a parent: the change it comes from. */
  from?: Change
  /** Heard from another tab of the app. */
  elsewhere?: boolean
  /** A picker's form saying again what its write announced (with `by`): lists heard it already and don't load twice. */
  repeat?: boolean
}

export type ChangeHandler = (change: Change) => void

interface ChangeModule {
  key: string
  path?: string
  refreshes: string[]
}

const handlers = new Map<string, Set<ChangeHandler>>()
let known: ChangeModule[] = []
const recent = new Map<string, number>()
const REPEAT_MS = 10_000

/** modules.ts registers what the modules declare: their key, path and the modules they belong to. */
export function registerChangeModules(mods: { key: string; path?: string; refreshes?: string[]; extraTabs?: { on: string; child?: unknown }[] }[]): void {
  known = mods.map((m) => ({
    key: m.key,
    path: m.path,
    // a child tab on another module's page is a module that belongs to that one
    refreshes: [...new Set([...(m.refreshes ?? []), ...(m.extraTabs ?? []).filter((x) => x.child).map((x) => String(x.on).split('.')[0])])].filter((k) => k !== m.key),
  }))
}

const squash = (s: string) => s.replace(/[-_\s]/g, '').toLowerCase()

/** The module key a picker or a path names ('locations', 'Locations', 'task-notes'); the name itself when none matches. */
export function moduleKeyOf(name: string): string {
  const n = squash(name)
  return known.find((m) => m.key.toLowerCase() === n || m.path === name || (m.path && squash(m.path) === n))?.key ?? name
}

/** The module whose path an API path starts with (/tasks/…), or undefined. */
export function moduleOfPath(path: string): string | undefined {
  const first = path.replace(/^\/+/, '').split(/[/?#]/)[0]
  return first ? known.find((m) => m.path === first)?.key : undefined
}

/** Listens to one module's changes ('*' for every module's). Returns stop(); inside a component it stops when it goes. */
export function onChange(module: string, handler: ChangeHandler): () => void {
  const key = module === '*' ? '*' : moduleKeyOf(module)
  const set = handlers.get(key) ?? new Set<ChangeHandler>()
  set.add(handler)
  handlers.set(key, set)
  const stop = () => void handlers.get(key)?.delete(handler)
  if (getCurrentScope()) onScopeDispose(stop)
  return stop
}

function hear(c: Change): void {
  for (const h of [...(handlers.get(c.module) ?? []), ...(handlers.get('*') ?? [])]) {
    try {
      h(c)
    } catch (e) {
      console.error(e)
    }
  }
}

/* ---- other tabs: the same user in the same organization */

let audience: () => { organization: string | null; user: string | number | null } = () => ({ organization: null, user: null })
let channel: BroadcastChannel | null | undefined

/** The organization's frame says whose changes these are, so another tab of someone else (or elsewhere) ignores them. */
export function setChangeAudience(who: () => { organization: string | null; user: string | number | null }): void {
  audience = who
  openChannel()
}

function openChannel(): BroadcastChannel | null {
  if (channel !== undefined) return channel
  channel = typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel('bootbox-changes')
  // outside a browser (a test run) an open channel would keep the process alive
  ;(channel as unknown as { unref?: () => void } | null)?.unref?.()
  if (channel)
    channel.onmessage = (e: MessageEvent) => {
      const m = (e.data ?? {}) as Partial<Change> & { organization?: string | null; user?: string | number | null }
      const me = audience()
      if (!m.module || !m.change || !me.organization || m.organization !== me.organization || String(m.user) !== String(me.user)) return
      hear({ module: m.module, id: m.id ?? null, change: m.change, by: null, elsewhere: true })
    }
  return channel
}

/** Tells every open list, page, dialog and picker of the module (and of the modules it belongs to), here and in other tabs. */
export function announceChange(c: Change): void {
  const module = moduleKeyOf(c.module)
  const sig = `${module}|${c.id ?? ''}|${c.change}`
  const now = Date.now()
  // the picker's form says it again after its write did (with `by`): lists heard it already
  const repeat = !!c.by && (recent.get(sig) ?? 0) > now - REPEAT_MS
  if (!c.by) recent.set(sig, now)
  if (recent.size > 50) recent.delete(recent.keys().next().value as string)
  const change: Change = { ...c, module, ...(repeat ? { repeat: true } : {}) }
  hear(change)
  if (repeat) return
  for (const parent of known.find((m) => m.key === module)?.refreshes ?? []) hear({ module: parent, id: null, change: 'updated', from: change })
  const me = audience()
  try {
    openChannel()?.postMessage({ module, id: c.id ?? null, change: c.change, organization: me.organization, user: me.user })
  } catch {
    // another tab misses it; this one heard it
  }
}

const isId = (s: string | undefined) => !!s && (/^\d+$/.test(s) || /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(s))

/**
 * What a successful write through api() changed, announced: the module is the one whose path the request starts with,
 * the record the uuid after it (or the new record's, for a create). A list's own requests (/tasks/list/export) and a
 * save that became a request for approval change no record.
 */
export function announceWrite(path: string, method: string, answer: unknown): void {
  const module = moduleOfPath(path)
  if (!module) return
  const parts = path.replace(/^\/+/, '').split(/[?#]/)[0].split('/')
  if (parts[1] === 'list' || parts[1] === 'select') return
  const data = (answer as { data?: unknown } | null)?.data as Record<string, unknown> | null | undefined
  if (data && typeof data === 'object' && 'approval_request' in data) return
  const last = parts[parts.length - 1]
  const change: ChangeKind = method === 'DELETE' || last === 'delete' ? 'deleted' : parts[1] === 'create' && parts.length === 2 ? 'created' : 'updated'
  const own = isId(parts[1]) ? parts[1] : null
  const made = data && typeof data === 'object' && !Array.isArray(data) ? ((data.uuid ?? data.id ?? null) as string | number | null) : null
  // a save that answers with another record of the module (a shared role's first change makes the organization's own
  // copy, a duplicate is new): the change is that record's, so the page still on the old address isn't reloaded into a 404
  const moved = own && change === 'updated' && parts.length === 3 && typeof made === 'string' && isId(made) && made !== own ? made : null
  // under a record (/tasks/<uuid>/notes/create): a change to that record
  announceChange({ module, id: moved ?? own ?? (change === 'created' ? made : null), change: own && parts.length > 3 ? 'updated' : change, record: change === 'created' && data && typeof data === 'object' ? data : null })
}
