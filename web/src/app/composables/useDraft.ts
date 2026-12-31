import { effectScope, getCurrentInstance, getCurrentScope, inject, onScopeDispose, provide, ref, watch, type InjectionKey, type Ref } from 'vue'
import { backend } from '@/app/backend'
import { api } from '@/app/lib/api'
import { onAsked } from '@/app/lib/held'

/**
 * Server drafts for create/edit forms (FRONTEND_RULES → "Drafts").
 *
 *   POST /drafts/save        { module, module_group, form_type, record_key, payload }
 *   GET  /drafts/find        ?module&module_group&form_type&record_key → { uuid, payload, updated_at } | null
 *   GET  /drafts/for-context ?module&module_group → create drafts of this form, newest first
 *   GET  /drafts             → every draft of mine ("My drafts")
 *   DELETE /drafts/{uuid}
 *
 * Autosave 4 s after the last change. Create keeps several drafts (each create session gets its own
 * client-generated record_key, resumed from a picker); edit keeps one per record (record_key = the
 * record's uuid), offered back through a Restore banner, and autosave pauses until it is answered.
 * A form changed back to how it started drops its draft. Never store secrets: list them in `exclude`.
 */

export type DraftFormType = 'create' | 'edit'
export type DraftState = 'idle' | 'dirty' | 'saving' | 'saved' | 'error'
export type DraftPayload = Record<string, unknown>

export interface DraftSummary {
  uuid: string
  module: string
  module_group?: string
  form_type: DraftFormType
  record_key: string
  updated_at: string
  /** Shown in the pickers when the server stores one; otherwise the module name is shown. */
  title?: string
}

export interface DraftRecord {
  uuid: string
  payload: DraftPayload
  updated_at: string
}

export interface DraftKey {
  module: string
  module_group: string
  form_type: DraftFormType
  record_key: string
}

export interface DraftsClient {
  save(body: DraftKey & { payload: DraftPayload; title?: string }): Promise<{ uuid: string }>
  find(query: DraftKey): Promise<DraftRecord | null>
  forContext(query: { module: string; module_group: string }): Promise<DraftSummary[]>
  mine(): Promise<DraftSummary[]>
  discard(uuid: string): Promise<void>
}

type Envelope<T> = { data: T }

export const apiDraftsClient: DraftsClient = {
  async save(body) {
    const res = await api<Envelope<{ uuid: string }>>('/drafts/save', { method: 'POST', quiet: true, body })
    return res.data
  },
  async find(query) {
    const res = await api<Envelope<DraftRecord | null>>('/drafts/find', { query: { ...query } })
    return res.data ?? null
  },
  async forContext(query) {
    const res = await api<Envelope<Omit<DraftSummary, 'module' | 'form_type'>[]>>('/drafts/for-context', { query })
    return (res.data ?? []).map((d) => ({ ...d, module: query.module, module_group: query.module_group, form_type: 'create' as const }))
  },
  async mine() {
    const res = await api<Envelope<{ drafts: DraftSummary[] }>>('/drafts')
    return res.data?.drafts ?? []
  },
  async discard(uuid) {
    await api(`/drafts/${encodeURIComponent(uuid)}`, { method: 'DELETE', quiet: true })
  },
}

/**
 * drafts kept in this browser, for a backend that has no drafts of its own. Same behavior as the server's,
 * per browser profile; storage that is blocked keeps nothing and never fails a form.
 */
const BROWSER_DRAFTS_KEY = 'bootbox.drafts'
type StoredDraft = DraftSummary & { payload: DraftPayload }
function readDrafts(): StoredDraft[] {
  try {
    const parsed: unknown = JSON.parse(localStorage.getItem(BROWSER_DRAFTS_KEY) ?? '[]')
    return Array.isArray(parsed) ? (parsed as StoredDraft[]) : []
  } catch {
    return []
  }
}
function writeDrafts(list: StoredDraft[]) {
  try {
    localStorage.setItem(BROWSER_DRAFTS_KEY, JSON.stringify(list))
  } catch {
    /* storage blocked or full: the draft is not kept */
  }
}
const sameKey = (d: DraftSummary, k: DraftKey) => d.module === k.module && (d.module_group ?? '') === k.module_group && d.form_type === k.form_type && d.record_key === k.record_key
function summary(d: StoredDraft): DraftSummary {
  const rest: Partial<StoredDraft> = { ...d }
  delete rest.payload
  return rest as DraftSummary
}
const newest = (a: DraftSummary, b: DraftSummary) => b.updated_at.localeCompare(a.updated_at)

export const browserDraftsClient: DraftsClient = {
  async save(body) {
    const list = readDrafts()
    const found = list.find((d) => sameKey(d, body))
    const updated_at = new Date().toISOString()
    if (found) Object.assign(found, { payload: body.payload, title: body.title ?? found.title, updated_at })
    else list.push({ uuid: newDraftKey(), module: body.module, module_group: body.module_group, form_type: body.form_type, record_key: body.record_key, title: body.title, payload: body.payload, updated_at })
    writeDrafts(list)
    return { uuid: (found ?? list[list.length - 1]).uuid }
  },
  async find(query) {
    const d = readDrafts().find((x) => sameKey(x, query))
    return d ? { uuid: d.uuid, payload: d.payload, updated_at: d.updated_at } : null
  },
  async forContext(query) {
    return readDrafts()
      .filter((d) => d.module === query.module && (d.module_group ?? '') === query.module_group && d.form_type === 'create')
      .map(summary)
      .sort(newest)
  },
  async mine() {
    return readDrafts().map(summary).sort(newest)
  },
  async discard(uuid) {
    writeDrafts(readDrafts().filter((d) => d.uuid !== uuid))
  },
}

/** The drafts this backend keeps: the server's, or this browser's. */
export function defaultDraftsClient(): DraftsClient {
  const b = backend()
  return b.capabilities.serverDrafts ? apiDraftsClient : (b.drafts ?? browserDraftsClient)
}

export const draftsClientKey: InjectionKey<DraftsClient> = Symbol('draftsClient')

export function provideDraftsClient(client: DraftsClient) {
  provide(draftsClientKey, client)
  return client
}

export function useDraftsClient(): DraftsClient {
  return inject(draftsClientKey, null) ?? defaultDraftsClient()
}

export const DRAFT_AUTOSAVE_MS = 4000

export interface FormDraftOptions<P extends DraftPayload = DraftPayload> {
  module: string
  /** Module group the drafts backend namespaces by. */
  moduleGroup?: string
  /** Edit forms: the record's uuid. Omitted for create forms. */
  uuid?: string | (() => string | undefined)
  /** Human title for the pickers, e.g. "New location: Dodoma Branch". */
  title?: () => string
  getPayload: () => P
  applyPayload: (payload: P) => void
  /** Keys never stored (passwords, tokens, OTPs). */
  exclude?: string[]
  client?: DraftsClient
  delay?: number
}

export interface FormDraft {
  /** The module whose record the form saves. */
  module: string
  isEdit: boolean
  state: Ref<DraftState>
  savedAt: Ref<number | null>
  /** Create forms: this form's drafts, newest first. */
  list: Ref<DraftSummary[]>
  /** Edit forms: the draft waiting for Restore or Discard. */
  pendingRestore: Ref<DraftRecord | null>
  /** The record_key the open form saves under. */
  key: Ref<string | null>
  armed: Ref<boolean>
  arm(): Promise<void>
  touch(): void
  /** `manual` marks a "Save draft" click; it saves the same way (the caller confirms it). */
  save(manual?: boolean): Promise<void>
  flush(): Promise<void>
  resume(draft: DraftSummary): Promise<void>
  restore(): void
  dismiss(): Promise<void>
  deleteDraft(draft: DraftSummary): Promise<void>
  discardOnSuccess(): Promise<void>
}

export function newDraftKey(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') return crypto.randomUUID()
  return `dk-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`
}

export function useFormDraft<P extends DraftPayload = DraftPayload>(o: FormDraftOptions<P>): FormDraft {
  const client = o.client ?? (getCurrentInstance() ? useDraftsClient() : defaultDraftsClient())
  const delay = o.delay ?? DRAFT_AUTOSAVE_MS
  const moduleGroup = o.moduleGroup ?? 'Core'
  const recordUuid = () => (typeof o.uuid === 'function' ? o.uuid() : o.uuid)
  const isEdit = o.uuid !== undefined
  const formType: DraftFormType = isEdit ? 'edit' : 'create'

  const state = ref<DraftState>('idle')
  const savedAt = ref<number | null>(null)
  const list = ref<DraftSummary[]>([])
  const pendingRestore = ref<DraftRecord | null>(null)
  const key = ref<string | null>(isEdit ? (recordUuid() ?? null) : null)
  const armed = ref(false)
  let saves = 0 // how often the record itself was saved: a draft sent before that is not kept after it

  let draftUuid: string | null = null
  let initial = ''
  let lastSaved = ''
  let timer: ReturnType<typeof setTimeout> | null = null
  let scope = effectScope(true)

  const payload = (): DraftPayload => {
    const p: DraftPayload = { ...o.getPayload() }
    ;(o.exclude ?? []).forEach((k) => delete p[k])
    return p
  }
  const snapshot = () => JSON.stringify(payload())
  const clearTimer = () => {
    if (timer) clearTimeout(timer)
    timer = null
  }

  async function arm() {
    initial = snapshot()
    lastSaved = initial
    if (!armed.value) {
      scope.stop()
      scope = effectScope(true)
      scope.run(() => watch(snapshot, () => touch()))
    }
    armed.value = true
    try {
      if (isEdit) {
        const rk = recordUuid()
        pendingRestore.value = rk ? await client.find({ module: o.module, module_group: moduleGroup, form_type: 'edit', record_key: rk }) : null
      } else {
        list.value = await client.forContext({ module: o.module, module_group: moduleGroup })
      }
    } catch {
      // Drafts are a convenience: the form keeps working when they cannot be fetched.
    }
  }

  function touch() {
    if (!armed.value || pendingRestore.value) return
    if (snapshot() === lastSaved && state.value !== 'dirty') return
    clearTimer()
    state.value = 'dirty'
    timer = setTimeout(() => void save(), delay)
  }

  async function discard() {
    const uuid = draftUuid
    draftUuid = null
    if (!isEdit) key.value = null
    state.value = 'idle'
    savedAt.value = null
    lastSaved = initial
    if (uuid) {
      list.value = list.value.filter((d) => d.uuid !== uuid)
      await client.discard(uuid).catch(() => undefined)
    }
  }

  async function save() {
    if (pendingRestore.value) return
    clearTimer()
    const now = snapshot()
    if (now === initial) {
      await discard() // changed back to how it started
      return
    }
    if (!key.value) key.value = isEdit ? (recordUuid() ?? null) : newDraftKey()
    if (!key.value) return
    state.value = 'saving'
    const sentIn = saves
    try {
      const res = await client.save({ module: o.module, module_group: moduleGroup, form_type: formType, record_key: key.value, payload: JSON.parse(now), title: o.title?.() })
      if (sentIn !== saves) return void client.discard(res.uuid).catch(() => undefined)
      draftUuid = res.uuid
      lastSaved = now
      savedAt.value = Date.now()
      // Typing during the request keeps the form dirty (its timer is already running).
      state.value = snapshot() === now ? 'saved' : 'dirty'
    } catch {
      if (sentIn === saves) state.value = 'error'
    }
  }

  async function flush() {
    if (state.value === 'dirty') await save()
    else clearTimer()
  }

  function adopt(record: DraftRecord, recordKey: string) {
    o.applyPayload(record.payload as P)
    draftUuid = record.uuid
    key.value = recordKey
    initial = '__restored__'
    lastSaved = snapshot()
    state.value = 'saved'
    savedAt.value = Date.parse(record.updated_at) || Date.now()
  }

  async function resume(d: DraftSummary) {
    clearTimer()
    const record = await client.find({ module: o.module, module_group: moduleGroup, form_type: 'create', record_key: d.record_key }).catch(() => null)
    if (record) adopt(record, d.record_key)
  }

  function restore() {
    const record = pendingRestore.value
    if (!record) return
    pendingRestore.value = null
    adopt(record, recordUuid() ?? key.value ?? '')
  }

  async function dismiss() {
    const record = pendingRestore.value
    pendingRestore.value = null
    if (record) await client.discard(record.uuid).catch(() => undefined)
  }

  async function deleteDraft(d: DraftSummary) {
    list.value = list.value.filter((x) => x.uuid !== d.uuid)
    if (d.record_key === key.value) {
      draftUuid = null
      key.value = null
      state.value = 'idle'
      savedAt.value = null
    }
    await client.discard(d.uuid).catch(() => undefined)
  }

  async function discardOnSuccess() {
    saves++
    clearTimer()
    armed.value = false
    scope.stop()
    await discard()
  }

  if (getCurrentScope()) {
    onScopeDispose(() => {
      scope.stop()
      if (state.value === 'dirty') void save() // closing keeps the work
      clearTimer()
    })
  }

  // the save was sent for approval: the request holds what was typed
  onAsked(o.module, () => (isEdit ? recordUuid() : null), () => void discardOnSuccess())

  return { module: o.module, isEdit, state, savedAt, list, pendingRestore, key, armed, arm, touch, save, flush, resume, restore, dismiss, deleteDraft, discardOnSuccess }
}
