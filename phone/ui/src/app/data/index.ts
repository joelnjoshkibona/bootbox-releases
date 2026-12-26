import { api } from '@/app/lib/api'
import { backend } from '@/app/backend'
import { payload } from '@/app/lib/payload'
import { BASE as LOCAL_BASE, local } from './local'
import { announceChange } from '@/app/dialogs/changes'

/**
 * the phone's one data layer. Screens and modules call these five, never the API or the phone's store directly,
 * so the same screens work in every data mode:
 *
 *   connected   the API is the truth (the default)
 *   phone       the phone's own Laravel and SQLite hold the data; there is no server (on-the-phone mode)
 *   sync        a working copy on the phone plus a queue of changes the app sends when there is signal (app/sync)
 *
 * The mode is APP_DATA_MODE in phone/.env, baked in as VITE_DATA_MODE by scripts/build-web.sh. In phone and sync modes
 * the records live in the phone's one store; `module` is the API module's key (Tasks, PriceLists).
 */
/** A form's fixed fields sent with a create (src/app/forms.ts). */
export interface SavedContext {
  lock: Record<string, string | number>
  hide: Record<string, string | number>
}

export type DataMode = 'connected' | 'phone' | 'sync'
export const DATA_MODE: DataMode = ((import.meta.env.VITE_DATA_MODE as DataMode | undefined) ?? 'connected')

export interface ListQuery {
  filters?: Record<string, { operator: string; value: unknown }>
  params?: { page?: number; per_page?: number; sort?: string; order?: 'asc' | 'desc' }
}
export interface ListPage<T> {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export interface DataLayer {
  list<T>(module: string, query?: ListQuery, signal?: AbortSignal, parent?: ParentScope): Promise<ListPage<T>>
  view<T>(module: string, id: string, signal?: AbortSignal): Promise<T>
  /** `context`: a form opened with settings (src/app/forms.ts, savedContext) sends its fixed fields with a create, to be checked where it lands. */
  save<T>(module: string, record: Record<string, unknown>, id?: string, parent?: ParentScope, context?: SavedContext): Promise<T>
  remove(module: string, id: string): Promise<void>
  /**
   * A record action. `changes` is what the action declares it does to the record (the status it moves to, the
   * fields it sets): on the phone it is applied at once; the server's own service decides in the end.
   */
  action<T>(module: string, name: string, id: string, input?: Record<string, unknown>, changes?: Record<string, unknown>): Promise<T>
}

/**
 * how another record links to this one: its server id when it has one, else its uuid (a record made on the phone has
 * no id until it is synced; with no server, never). The sync push turns a uuid link into the id.
 */
export function linkOf(record: { id?: unknown; uuid?: unknown }): number | string {
  return record.id !== undefined && record.id !== null && record.id !== '' ? Number(record.id) : String(record.uuid)
}

/** Whether a link points at this record (by id or by uuid). */
export const linksTo = (link: unknown, record: { id?: unknown; uuid?: unknown }) => link !== null && link !== undefined && link !== '' && (String(link) === String(record.uuid) || (record.id != null && String(link) === String(record.id)))

/**
 * a child's rows under its parent. Connected, they come through the parent's child routes
 * (/{parent}/{uuid}/{key}/…, the server sets the link); on the phone and in sync, from the phone's copy by `via`.
 */
export interface ParentScope {
  /** The parent module's key (Tasks). */
  module: string
  /** The parent record. */
  record: { id?: unknown; uuid: string }
  /** The tab's key (notes) and the child's column that points at the parent (task_id). */
  key: string
  via: string
}

/** The module's API path: Tasks → tasks, PriceLists → price-lists. */
export const modulePath = (module: string) => module.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase()

/** A child's base path under its parent: /tasks/{uuid}/notes; else the module's own. */
const basePath = (module: string, parent?: ParentScope) => (parent ? `/${modulePath(parent.module)}/${parent.record.uuid}/${modulePath(parent.key)}` : `/${modulePath(module)}`)

/** The kit's API: what `connected` uses for every part the product's backend leaves out. */
export const kitData: DataLayer = {
  list: async (module, query = {}, signal, parent) => payload(await api(`${basePath(module, parent)}/list`, { query: query as Record<string, unknown>, signal })),
  view: async (module, id, signal) => payload(await api(`/${modulePath(module)}/${id}/view`, { signal })),
  save: async (module, record, id, parent, context) => payload(await api(id ? `${basePath(module, parent)}/${id}/edit` : `${basePath(module, parent)}/create`, { method: id ? 'PUT' : 'POST', body: !id && context ? { ...record, context } : record })),
  remove: async (module, id) => void (await api(`/${modulePath(module)}/${id}/delete`, { method: 'DELETE' })),
  action: async (module, name, id, input = {}) => payload(await api(`/${modulePath(module)}/${id}/${name}`, { method: 'POST', body: input })),
}

/** Connected: the product's backend's own part (defineBackend({ data })), else the kit's API. Asked at each call, so a backend installed at start-up is used. */
export const connected: DataLayer = {
  list: (module, query, signal, parent) => (backend().data?.list ?? kitData.list)(module, query, signal, parent),
  view: (module, id, signal) => (backend().data?.view ?? kitData.view)(module, id, signal),
  save: (module, record, id, parent, context) => (backend().data?.save ?? kitData.save)(module, record, id, parent, context),
  remove: (module, id) => (backend().data?.remove ?? kitData.remove)(module, id),
  action: (module, name, id, input, changes) => (backend().data?.action ?? kitData.action)(module, name, id, input, changes),
}

/** Called after every write in sync mode (app/sync sends it soon); set by app/sync so this file needs nothing from it. */
export const dataHooks: {
  onLocalWrite: (() => void) | null
  /** Deletes a record, or asks for it while deleting waits for approval (app/lib/removeOrAsk.ts sets it). */
  remove: ((module: string, id: string, now: () => Promise<void>) => Promise<void>) | null
  /** Saves a record, or asks for it while saving waits for approval (app/lib/saveOrAsk.ts sets it). */
  save: (<T>(args: Parameters<DataLayer['save']>, now: () => Promise<T>) => Promise<T>) | null
} = { onLocalWrite: null, remove: null, save: null }

/** On the phone: a child's rows are those whose `via` links to the parent, by its id or its uuid. */
function underParent(query: ListQuery, parent?: ParentScope): ListQuery {
  if (!parent) return query
  const links = [parent.record.uuid, ...(parent.record.id != null && parent.record.id !== '' ? [Number(parent.record.id)] : [])]
  return { ...query, filters: { ...(query.filters ?? {}), [parent.via]: { operator: 'in', value: links } } }
}

export const onPhone: DataLayer = {
  list: (module, query = {}, signal, parent) => local(`/${module}/list`, { query: underParent(query, parent) as Record<string, unknown>, signal }),
  view: (module, id, signal) => local(`/${module}/${encodeURIComponent(id)}/view`, { signal }),
  save: async (module, record, id, parent, context) => {
    const body = parent ? { ...record, [parent.via]: linkOf(parent.record) } : record
    const saved = await local<never>(`/${module}/save`, { method: 'POST', body: { record: body, id, ...(!id && context ? { context } : {}) } })
    dataHooks.onLocalWrite?.()
    return saved
  },
  remove: async (module, id) => {
    await local(`/${module}/${encodeURIComponent(id)}/delete`, { method: 'DELETE' })
    dataHooks.onLocalWrite?.()
  },
  // in sync mode an action is queued like an edit (what it declares shows at once; Sync now runs it on the server);
  // on the phone an action that declares its changes is applied here, any other needs a server
  action: async (module, name, id, input = {}, changes) => {
    if (DATA_MODE !== 'sync' && !changes) throw new Error(`${module}.${name} needs the server; on-the-phone mode has none.`)
    const record = await local<never>(`/${module}/${encodeURIComponent(id)}/action`, { method: 'POST', body: { name, input, changes: changes ?? {} } })
    dataHooks.onLocalWrite?.()
    return record
  },
}

export function layerFor(mode: DataMode): DataLayer {
  return mode === 'connected' ? connected : onPhone
}

const layer = layerFor(DATA_MODE)

/* ---- which record a read is for: a record page (useRecord) asks, so it hears that record's changes */

let reading: { module: string; id: string }[] | null = null

/** Runs `read` and answers the records it asked data.view for (the call made before its first await). */
export function readsOf<T>(read: () => T): { result: T; records: { module: string; id: string }[] } {
  const before = reading
  reading = []
  try {
    const result = read()
    return { result, records: reading }
  } finally {
    reading = before
  }
}

const uuidOf = (r: unknown): string | number | null => {
  const x = r as { uuid?: unknown; id?: unknown } | null
  return x && typeof x === 'object' ? ((x.uuid ?? x.id ?? null) as string | number | null) : null
}

/**
 * What a successful write changed, told to whatever is open (app/dialogs/changes.ts): a save is its record created or
 * updated, a delete deleted, an action updated. A save that became a request for approval (NotSavedYet) changed nothing
 * and is never told. A child saved under its parent changes the parent too (its `refreshes`, or its tab).
 */
async function told<T>(module: string, change: 'created' | 'updated' | 'deleted', id: string | undefined, write: Promise<T>): Promise<T> {
  const answer = await write
  const own = change === 'created' ? uuidOf(answer) : (id ?? uuidOf(answer))
  announceChange({ module, id: own, change, record: change === 'deleted' || !answer || typeof answer !== 'object' ? null : (answer as Record<string, unknown>) })
  return answer
}

export const data: DataLayer = {
  ...layer,
  view: (module, id, signal) => {
    reading?.push({ module, id })
    return layer.view(module, id, signal)
  },
  // every save on the phone passes here too
  save: <T>(...args: Parameters<DataLayer['save']>) => told(args[0], args[2] ? 'updated' : 'created', args[2], dataHooks.save ? dataHooks.save<T>(args, () => layer.save<T>(...args)) : layer.save<T>(...args)),
  // every delete on the phone passes here, whichever screen it comes from
  remove: (module, id) => told(module, 'deleted', id, dataHooks.remove ? dataHooks.remove(module, id, () => layer.remove(module, id)) : layer.remove(module, id)),
  action: (module, name, id, input, changes) => told(module, 'updated', id, layer.action(module, name, id, input, changes)),
}

/** a file the user took or picked for a media column. */
export interface PickedFile {
  name: string
  mime: string
  /** the file's bytes, base64 */
  base64: string
}

const bytesOf = (base64: string) => Uint8Array.from(atob(base64), (c) => c.charCodeAt(0))
const LOCAL_FILE = /^local:([0-9a-z]{26})$/

/**
 * files for media columns. Connected, a file goes to the Media library at once and the column holds its uuid; in
 * sync and on-the-phone modes the phone keeps it and the column holds `local:<id>` (in sync mode it is sent after its
 * record and the record then holds the server's uuid).
 */
export interface MediaFiles {
  /** Keeps a file; answers what the column holds (the server's uuid, or `local:<id>` on the phone). */
  put(file: PickedFile): Promise<string>
  /** A URL to show a column's file, or null when it cannot be had. */
  url(value: string): Promise<string | null>
}

export const mediaFiles: MediaFiles = {
  async put(file: PickedFile): Promise<string> {
    if (DATA_MODE === 'connected') {
      if (backend().media?.put) return backend().media!.put!(file)
      const form = new FormData()
      form.append('file', new Blob([bytesOf(file.base64)], { type: file.mime }), file.name)
      return payload<{ uuid: string }>(await api('/media/attach', { method: 'POST', body: form })).uuid
    }
    return (await local<{ ref: string }>('/files', { method: 'POST', body: { name: file.name, mime: file.mime, data: file.base64 } })).ref
  },
  /** A URL to show a column's file: the phone's own copy, or the server's (fetched with the sign-in); null when it cannot be had. */
  async url(value: string): Promise<string | null> {
    const own = LOCAL_FILE.exec(value)
    if (own) return `${LOCAL_BASE}/files/${own[1]}`
    if (backend().media?.url) return backend().media!.url!(value)
    try {
      const res = await api<Response>(`/media/${encodeURIComponent(value)}/view`, { raw: true })
      return res.ok ? URL.createObjectURL(await res.blob()) : null
    } catch {
      return null // no signal: the server's file is not on the phone
    }
  },
}

/**
 * the approval gate an action that may wait for approval goes through: is a workflow in force for it,
 * and sending the request. Always the server's (an approval action is never queued).
 */
export const approvalGate = {
  check: async (action: string, subject: { type: string; id: string | number }) =>
    payload(await api(`/approvals/gate?${new URLSearchParams({ action, subject_type: subject.type, subject_id: String(subject.id) }).toString()}`)),
  send: async (input: { action: string; subject: { type: string; id: string | number }; note: string; data: Record<string, unknown> }) =>
    payload(await api('/approvals/gate/requests', { method: 'POST', body: { action: input.action, subject_type: input.subject.type, subject_id: input.subject.id, note: input.note, data: input.data } })),
}
