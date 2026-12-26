import { getCurrentScope, onScopeDispose } from 'vue'

/*
 * One signal for every change, the web's (web/src/app/dialogs/changes.ts) under the same names, so what is open
 * refreshes by itself after something on top saved, or after the sync brought something in:
 *
 *   announceChange({ module: 'Tasks', id: uuid, change: 'created' | 'updated' | 'deleted', by? })
 *   const stop = onChange('Tasks', (c) => …)      // stopped by itself when the component that listens goes
 *
 * Every successful write through the data layer announces itself (app/data: data.save is created or updated, data.remove
 * deleted, data.action updated), connected or on the phone, so a module's sheets, actions and deletes need no code of
 * their own; in sync mode the records the sync brings are announced too (app/sync/sync.ts).
 *
 * Open lists (usePagedList), record pages (useRecord) and pickers (RecordPick) listen and refresh quietly, keeping what
 * is shown meanwhile. A module that belongs to another names it (`refreshes: ['Tasks']` in defineModule; a child tab,
 * `tabOn`, says it too): a change to it is announced to the parent as well. `by` is the form that saved, when it was
 * opened from a picker's create row: only that picker picks the new record.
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
  /** Brought by the sync from the server (someone else's change), not made in this app. */
  elsewhere?: boolean
  /** A picker's form saying again what its write announced (with `by`): lists heard it already and don't load twice. */
  repeat?: boolean
}

export type ChangeHandler = (change: Change) => void

interface ChangeModule {
  key: string
  path: string
  refreshes: string[]
}

const handlers = new Map<string, Set<ChangeHandler>>()
let known: ChangeModule[] = []
const recent = new Map<string, number>()
const REPEAT_MS = 10_000

/** The module's path: Tasks → tasks, PriceLists → price-lists (app/data's modulePath, kept here so this file needs nothing). */
const pathOf = (key: string) => key.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase()

/** modules.ts registers what the modules declare: their key and the modules they belong to. */
export function registerChangeModules(mods: { key: string; refreshes?: string[]; tabOn?: Record<string, unknown> }[]): void {
  known = mods.map((m) => ({
    key: m.key,
    path: pathOf(m.key),
    // a child tab on another module's page is a module that belongs to that one
    refreshes: [...new Set([...(m.refreshes ?? []), ...Object.keys(m.tabOn ?? {})])].filter((k) => k !== m.key),
  }))
}

const squash = (s: string) => s.replace(/[-_\s]/g, '').toLowerCase()

const findModule = (name: string) => {
  const n = squash(name)
  return known.find((m) => m.key === name || m.key.toLowerCase() === n || m.path === name || squash(m.path) === n)
}

/** The module key a picker or a path names ('Tasks', 'tasks', 'task-notes'); the name itself when none matches. */
export function moduleKeyOf(name: string): string {
  return findModule(name)?.key ?? name
}

/**
 * The module a list reads, by what it is given: a module's key (a list through the data layer, 'Tasks') or an API path
 * ('/users/list'); undefined when it is neither.
 */
export function moduleOfList(endpoint: string): string | undefined {
  return endpoint.includes('/') ? moduleOfPath(endpoint) : findModule(endpoint)?.key
}

/** The module whose path an API path starts with (/tasks/…, tasks/list), or undefined. */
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

/** Tells every open list, page and picker of the module (and of the modules it belongs to). */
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
  for (const parent of known.find((m) => m.key === module)?.refreshes ?? []) hear({ module: parent, id: null, change: 'updated', from: change, elsewhere: c.elsewhere })
}

/** At most this many records of one module are announced one by one from a sync; more are one change to the module. */
const ONE_BY_ONE = 20

/**
 * What the sync brought, announced: one change per record, or one to the whole module when many came at once (a first
 * sync), so a list loads once and not once per record. `elsewhere`: the server's changes (someone else's); false for the
 * server's copy of what this phone sent.
 */
export function announceSynced(changes: { module: string; id: string; change: ChangeKind }[], elsewhere = true): void {
  const byModule = new Map<string, typeof changes>()
  for (const c of changes) byModule.set(c.module, [...(byModule.get(c.module) ?? []), c])
  for (const [module, list] of byModule) {
    if (list.length > ONE_BY_ONE) announceChange({ module, id: null, change: 'updated', elsewhere })
    else for (const c of list) announceChange({ module, id: c.id, change: c.change, elsewhere })
  }
}
