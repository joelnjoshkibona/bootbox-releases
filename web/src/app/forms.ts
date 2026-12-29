import { computed, defineAsyncComponent, markRaw, onBeforeUnmount, reactive, watch, type Component } from 'vue'
import { useRoute, useRouter, type LocationQuery, type LocationQueryRaw, type RouteRecordRaw } from 'vue-router'
import { api, ApiError } from '@/app/lib/api'
import { closeModal, openModal } from '@/app/composables/useModal'
import { i18n } from '@/app/i18n'
import { useAuthStore } from '@/app/stores/auth'
import { toast } from '@/components/app/toast'
import { announceChange } from '@/app/dialogs/changes'

/*
 * a module's form opened with settings (form context), from any screen or from a link:
 *
 *   openForm('locations.create', { lock: { parent_id: arusha.uuid }, title: 'New location under Arusha', after: 'open' })
 *
 *   prefill  filled, can be changed        lock     shown with its value (LockedField), fixed
 *   hide     not shown, its value fixed     disable  shown grayed out, with the reason under it
 *   title    the dialog's title             after    what Save does next: 'stay' (another), 'open' (the new record), 'back'
 *   draft    a draft to resume (its key)                 or 'pick' (opened from a picker's create row, below)
 *
 * A user without the form's permission ('Locations.create'), or viewing as someone, gets a toast and no form.
 * The server checks the context first (GET /<module>/create/check: a lock to a record the user can't see is refused,
 * a toast says so and the plain form opens) and again on save (a locked or hidden field sent with another value is a
 * 422), so editing the link changes nothing. The open form is in the link,
 * `?form=locations.create&lock[parent_id]=<uuid>&hide[…]=…&prefill[…]=…&disable[…]=…&ftitle=…&after=open`:
 * a reload, a copied link, Back and Forward keep it; a link without `form=` closes it (its draft is kept).
 *
 * Forms stack like every dialog: one opened while another is open opens on top of it, and the link keeps the first.
 * A picker's create row opens its module's form with `after: 'pick'` (openPickForm): on top of the form the picker is in,
 * out of the link, with no Open full page and no create row in its own pickers, the typed text in the module's
 * `nameField` and the picker's `createLock` fields locked. Its save is announced with the form as `by`
 * (app/dialogs/changes.ts), and only the picker that opened it picks the new record.
 *
 * A form declared with `opens: 'page'` (a document with lines, a long form) goes to its own page instead of a dialog,
 * /:org/invoices/create or /:org/invoices/<uuid>/edit, with the same settings in the address; the call is the same. From
 * a picker it is still a dialog.
 *
 * A module declares its forms in its module.ts (`forms: { create: { component, title } }`); the API module names the
 * fields a form may fix (module.json form_context). The form component gets `context` and reads it through
 * useFormContext (components/app/forms).
 */
export type FormAfter = 'stay' | 'open' | 'back' | 'pick'

export interface FormContextInput {
  prefill?: Record<string, string | number>
  lock?: Record<string, string | number>
  hide?: Record<string, string | number>
  disable?: Record<string, string>
  title?: string
  after?: FormAfter
  draft?: string
}

/** One fixed field as the server named it: the value to send (an id for a reference), its uuid and its name. */
export interface FixedField {
  value: string | number
  uuid?: string | null
  label: string
}

/** What a form component gets: the settings, and the locked and hidden fields as the server resolved them. */
export interface FormContext extends Required<Omit<FormContextInput, 'title' | 'after' | 'draft'>> {
  title: string
  after: FormAfter | ''
  draft: string
  locked: Record<string, FixedField>
  hidden: Record<string, FixedField>
}

export interface FormDefinition {
  /** The form component: takes `open`, `context` (FormContext) and `page` (drawn as a full page); emits `update:open` and `saved`. */
  component: Component | (() => Promise<Component | { default: Component }>)
  /** i18n key of its usual title. */
  title: string
  /** What a user needs to open it: `{module}.{mode}` ('Locations.create') when left out, '' for a form anyone may open. */
  permission?: string
  /** The field a picker's typed text fills when its create row opens this form; default 'name'. */
  nameField?: string
  /** 'page': openForm goes to the form's own page, for a document with lines or a long form. Default 'dialog'. */
  opens?: 'dialog' | 'page'
  /** The page's width, from what the form holds: md 760px (default), lg 960px, xl 1100px. */
  width?: FormWidth
  /** The form draws its own cards on the page; without it, one card holds the form. */
  bare?: boolean
}
export type FormWidth = 'md' | 'lg' | 'xl'

export interface RegisteredForm {
  /** '<module path>.<mode>', e.g. 'locations.create': the link's form= value. */
  id: string
  /** The API path its check sits under (/locations/create/check). */
  path: string
  /** The module's key ('Locations'): what its saves are announced as. */
  module: string
  component: Component
  /** The component itself, loaded: what props it takes. */
  load: () => Promise<Component>
  title: string
  permission: string
  nameField: string
  mode: string
  opens: 'dialog' | 'page'
  width: FormWidth
  bare: boolean
}

const forms: RegisteredForm[] = []

const isLoader = (c: FormDefinition['component']): c is () => Promise<Component | { default: Component }> => typeof c === 'function' && !('setup' in c) && !('render' in c)
const asComponent = (c: FormDefinition['component']): Component => (isLoader(c) ? defineAsyncComponent(c as () => Promise<Component>) : (c as Component))
const loaderOf = (c: FormDefinition['component']) => async (): Promise<Component> => {
  if (!isLoader(c)) return c as Component
  const m = await c()
  return ('default' in (m as object) ? (m as { default: Component }).default : m) as Component
}

/** modules.ts registers what the modules declared (`path` and `forms`). */
export function registerForms(mods: { key: string; path?: string; forms?: Record<string, FormDefinition> }[]): void {
  forms.splice(0)
  for (const m of mods) {
    if (!m.forms || !m.path) continue
    for (const [mode, def] of Object.entries(m.forms)) forms.push({ id: `${m.path}.${mode}`, path: m.path, module: m.key, component: markRaw(asComponent(def.component)), load: loaderOf(def.component), title: def.title, permission: def.permission ?? `${m.key}.${mode}`, nameField: def.nameField ?? 'name', mode, opens: def.opens ?? 'dialog', width: def.width ?? 'md', bare: def.bare ?? false })
  }
}

/** The routes of the forms that open as a page, under /:org: /<module path>/create, /<module path>/:record/edit; any other mode with or without a record. */
export function formPageRoutes(component: RouteRecordRaw['component']): RouteRecordRaw[] {
  return forms.filter((f) => f.opens === 'page').flatMap((f) => {
    const at = (path: string, kind: string) => ({ path, name: `form-page:${f.id}${kind}`, component, meta: { label: f.title, form: f.id } }) as RouteRecordRaw
    const own = at(`${f.path}/${f.mode}`, '')
    const ofRecord = at(`${f.path}/:record/${f.mode}`, ':record')
    return f.mode === 'create' ? [own] : f.mode === 'edit' ? [ofRecord] : [own, ofRecord]
  })
}

/** A page form's address after /:org: its path (the record it is about is `prefill.id`) and its settings. Null for a form that opens in a dialog. */
export function formPageAddress(id: string, input: FormContextInput): { path: string; query: Record<string, string> } | null {
  const f = registeredForm(id)
  if (f?.opens !== 'page') return null
  const { id: record, ...prefill } = input.prefill ?? {}
  const query = serializeForm({ id, context: { ...emptyContext(), ...input, prefill, title: input.title ?? '', after: input.after ?? '', draft: '' } })
  delete query.form // the address says which form it is
  return { path: `/${f.path}${record !== undefined ? `/${encodeURIComponent(String(record))}` : ''}/${f.mode}`, query: { ...query, ...(input.draft ? { draft: input.draft } : {}) } }
}

export function registeredForm(id: string): RegisteredForm | undefined {
  return forms.find((f) => f.id === id)
}

/** A module's create form, by its key or its path ('Locations', 'locations', 'task-notes'): what its pickers open. */
export function createFormOf(module: string): RegisteredForm | undefined {
  const squashed = module.replace(/[-_]/g, '').toLowerCase()
  return forms.find((f) => f.id.endsWith('.create') && (f.module === module || f.path === module || f.module.toLowerCase() === squashed))
}

export function emptyContext(): FormContext {
  return { prefill: {}, lock: {}, hide: {}, disable: {}, title: '', after: '', draft: '', locked: {}, hidden: {} }
}

/* ---- the open form: the first one, the link's (a form opened over it stacks, out of the link) */

export interface OpenForm {
  id: string
  context: FormContext
  modalId: number
  /** Its host's own close (the draft is kept), registered when it mounts; a link that drops form= uses it. */
  requestClose?: () => void | Promise<void>
}
export const openFormState = reactive<{ current: OpenForm | null }>({ current: null })

const tr = (key: string, p: Record<string, unknown> = {}) => (i18n.global as unknown as { t: (k: string, p: Record<string, unknown>) => string }).t(key, p)

/**
 * Whether this user may open the form, asked before it opens: not while viewing as someone, and not without its
 * permission. Says why with a toast (unless `quiet`: a picker asks to know whether it offers its create row). The server
 * asks both again (its check, and the save).
 */
export function mayOpenForm(id: string, quiet = false): boolean {
  const f = registeredForm(id)
  let auth: ReturnType<typeof useAuthStore>
  try {
    auth = useAuthStore()
  } catch {
    return true // outside the app (a unit test with no store)
  }
  if (!f || !auth.profileLoaded) return true
  if (auth.viewAs) {
    if (!quiet) toast(tr('forms.readOnly'), tr('forms.readOnlyHelp'), 'Eye')
    return false
  }
  if (f.permission && !auth.can(f.permission)) {
    if (!quiet) toast(tr('forms.denied'), tr('forms.deniedHelp'), 'Lock')
    return false
  }
  return true
}

/** The server's answer on the fixed fields, or null when it refused them (the toast has said why). */
async function check(path: string, input: FormContextInput): Promise<Pick<FormContext, 'locked' | 'hidden'> | null> {
  const lock = input.lock ?? {}
  const hide = input.hide ?? {}
  if (!Object.keys(lock).length && !Object.keys(hide).length) return { locked: {}, hidden: {} }
  try {
    const res = await api<{ data: { locked: Record<string, FixedField>; hidden: Record<string, FixedField> } }>(`/${path}/create/check`, { query: { lock, hide } })
    return { locked: res.data.locked ?? {}, hidden: res.data.hidden ?? {} }
  } catch (e) {
    toast(tr('forms.refused'), e instanceof ApiError ? e.message : tr('forms.refusedHelp'), 'ShieldAlert')
    return null
  }
}

/** Goes to a page form; set while an organization's layout is on screen (useFormDialogLink). */
let goToPage: ((id: string, input: FormContextInput, replace: boolean) => Promise<void>) | null = null

/** The settings a form gets: what was asked, with the fixed fields as the server named them; the plain form when refused. */
export async function resolveContext(id: string, input: FormContextInput): Promise<FormContext> {
  const f = registeredForm(id)
  if (!f) throw new Error(`No form ${id}: declare it in its module.ts (forms)`)
  const fixed = await check(f.path, input)
  return fixed
    ? { ...emptyContext(), title: input.title ?? '', after: input.after ?? '', draft: input.draft ?? '', prefill: input.prefill ?? {}, lock: input.lock ?? {}, hide: input.hide ?? {}, disable: input.disable ?? {}, ...fixed }
    : emptyContext()
}

/**
 * Opens a module's form with its settings ('locations.create'), on top of whatever is open; resolves when the dialog
 * closes. A refused context opens the plain form. `props` go to the form as they are: a caller's own handler
 * (`onCreated`) takes the place of `after`. The first form is the link's; one opened over it is not.
 * `after: 'pick'` is the picker's: openPickForm.
 * A form that opens as a page resolves once the page is there, and takes no `props`: what opened it hears of the save
 * through onChange (app/dialogs/changes.ts).
 */
export async function openForm(id: string, input: FormContextInput = {}, props: Record<string, unknown> = {}): Promise<unknown> {
  if (input.after === 'pick') return (await openPickForm(id, input, props))?.closed
  const f = registeredForm(id)
  if (!f) throw new Error(`No form ${id}: declare it in its module.ts (forms)`)
  if (!mayOpenForm(id)) return undefined
  if (f.opens === 'page' && goToPage) return goToPage(id, input, false)
  const context = await resolveContext(id, input)
  const entry: OpenForm = { id, context, modalId: 0 }
  const first = !openFormState.current
  const handle = openModal(f.component, { ...props, context }, {
    onClose: () => {
      if (openFormState.current === entry) openFormState.current = null
    },
  })
  entry.modalId = handle.id
  if (first) openFormState.current = entry
  return handle.result
}

/** A form opened from a picker's create row: `by` is its dialog, which its save is announced with; `closed` resolves when it closes. */
export interface PickForm {
  by: number
  closed: Promise<unknown>
}

/* the forms open from a picker, bottom first */
const pickForms: { modalId: number; module: string }[] = []

/** True when this dialog (a modal-host entry) is a form opened from a picker: its own pickers offer no create row. */
export function isPickForm(modalId: number): boolean {
  return modalId > 0 && pickForms.some((p) => p.modalId === modalId)
}

/** The module of the form from a picker on top, if one is: a save of it that waits for approval says the field stays. */
export function pickFormOnTop(): string | null {
  return pickForms[pickForms.length - 1]?.module ?? null
}

/** The props a component declares, as their camelCase names. */
function propsOf(c: Component): Set<string> {
  const p = (c as { props?: string[] | Record<string, unknown> }).props
  return new Set(Array.isArray(p) ? p : Object.keys(p ?? {}))
}

const uuidOf = (x: unknown): string | number | null =>
  typeof x === 'string' || typeof x === 'number' ? x : x && typeof x === 'object' ? (((x as Record<string, unknown>).uuid ?? (x as Record<string, unknown>).id ?? null) as string | number | null) : null

/**
 * openForm(id, { prefill, lock, after: 'pick' }) for a picker: the form opens on top, out of the link (no Open full
 * page), and when it saves the new record is announced as created `by` this form. Forms tell their save through
 * `onSaved(row)` or `onCreated(uuid)` (the module's own forms), which this passes them. Null when it doesn't open.
 */
export async function openPickForm(id: string, input: FormContextInput = {}, props: Record<string, unknown> = {}): Promise<PickForm | null> {
  const f = registeredForm(id)
  if (!f) throw new Error(`No form ${id}: declare it in its module.ts (forms)`)
  if (!mayOpenForm(id)) return null
  const resolved = await resolveContext(id, { ...input, after: 'pick' })
  // a form that fills only what is prefilled (a generated one) starts with the fixed values too; the server checks them
  const fixed = Object.fromEntries(Object.entries({ ...resolved.hidden, ...resolved.locked }).map(([k, v]) => [k, v.value]))
  const context: FormContext = { ...resolved, after: 'pick', prefill: { ...fixed, ...resolved.prefill } }
  let by = 0
  const tell = (own?: unknown) =>
    (...args: unknown[]) => {
      const row = args[0]
      const uuid = uuidOf(row)
      if (uuid !== null) announceChange({ module: f.module, id: uuid, change: 'created', by, record: row && typeof row === 'object' ? (row as Record<string, unknown>) : null })
      if (typeof own === 'function') (own as (...a: unknown[]) => unknown)(...args)
    }
  // only the handlers the form takes: another would fall through to its dialog
  const takes = propsOf(await f.load().catch(() => f.component))
  const handlers = Object.fromEntries(['onSaved', 'onCreated'].filter((k) => takes.has(k)).map((k) => [k, tell(props[k])]))
  const handle = openModal(f.component, { ...props, context, ...handlers }, {
    onClose: () => {
      const i = pickForms.findIndex((p) => p.modalId === by)
      if (i >= 0) pickForms.splice(i, 1)
    },
  })
  by = handle.id
  pickForms.push({ modalId: by, module: f.module })
  return { by, closed: handle.result }
}

/** What a save sends besides its values (contextBody): a module's client takes it beside its own body. */
export interface ContextBody {
  context?: { lock: Record<string, string | number>; hide: Record<string, string | number> }
}

/** The body a save sends with its values when the form has fixed fields: `{ context: { lock, hide } }` (uuids as the link has them). */
export function contextBody(ctx: FormContext | undefined): ContextBody {
  if (!ctx || (!Object.keys(ctx.lock).length && !Object.keys(ctx.hide).length)) return {}
  return { context: { lock: ctx.lock, hide: ctx.hide } }
}

/* ---- the link */

const BAG = ['prefill', 'lock', 'hide', 'disable'] as const

/** The link's query for an open form (form=, lock[f]=, …, ftitle=, after=); empty when none is open. */
export function serializeForm(open: Pick<OpenForm, 'id' | 'context'> | null): Record<string, string> {
  if (!open) return {}
  const q: Record<string, string> = { form: open.id }
  for (const bag of BAG) for (const [k, v] of Object.entries(open.context[bag])) q[`${bag}[${k}]`] = String(v)
  if (open.context.title) q.ftitle = open.context.title
  if (open.context.after) q.after = open.context.after
  return q
}

/** The form and its settings a link asks for, or null. */
export function parseForm(query: LocationQuery): { id: string; input: FormContextInput } | null {
  const id = typeof query.form === 'string' ? query.form : ''
  return id ? { id, input: parseFormSettings(query) } : null
}

/** The settings in a link's query. */
export function parseFormSettings(query: LocationQuery): FormContextInput {
  const input: FormContextInput = {}
  for (const [key, value] of Object.entries(query)) {
    const m = /^(prefill|lock|hide|disable)\[([^\]]+)\]$/.exec(key)
    if (m && typeof value === 'string') ((input[m[1] as (typeof BAG)[number]] ??= {}) as Record<string, string>)[m[2]] = value
  }
  if (typeof query.ftitle === 'string') input.title = query.ftitle
  if (query.after === 'stay' || query.after === 'open' || query.after === 'back') input.after = query.after
  return input
}

const isFormKey = (k: string) => k === 'form' || k === 'ftitle' || k === 'after' || /^(prefill|lock|hide|disable)\[/.test(k)

/**
 * Keeps `?form=…` and the open form in step, both ways (mounted once in the organization's layout, beside the record
 * dialogs' link). Opening a form is a history entry, so Back closes it; closing one replaces the address. The full page
 * (FormPage) has the same address but draws the form itself: there it is no dialog's link.
 */
export function useFormDialogLink(): void {
  const route = useRoute()
  const router = useRouter()
  // a page that draws a form itself keeps that form's settings in its address: they are no dialog's
  const onFormPage = () => route.name === 'form-page' || !!route.meta.form
  const query = computed<LocationQuery>(() => (onFormPage() ? {} : route.query))
  const inLink = computed(() => JSON.stringify(Object.fromEntries(Object.entries(query.value).filter(([k]) => isFormKey(k)))))
  const go = async (id: string, input: FormContextInput, replace: boolean) => {
    const to = formPageAddress(id, input)
    if (!to) return
    // the open form keeps its draft first; if it can't, it stays open and so does this page
    const open = openFormState.current
    if (open?.requestClose) {
      await open.requestClose()
      if (openFormState.current === open) return
    }
    const list = `/${String(route.params.org)}/${registeredForm(id)!.path}`
    // where Back, Cancel and a save go; left out when that is the module's own list, which they go to anyway
    const from = replace || route.fullPath === list || onFormPage() ? (onFormPage() && typeof route.query.back === 'string' ? route.query.back : '') : route.fullPath
    const target = { path: `/${String(route.params.org)}${to.path}`, query: { ...to.query, ...(from ? { back: from } : {}) } }
    await (replace ? router.replace(target) : router.push(target))
  }
  goToPage = go
  watch(
    () => JSON.stringify(serializeForm(openFormState.current)),
    (now) => {
      if (now === inLink.value || onFormPage()) return // a form opened from the full page leaves the page's own address alone
      const next: LocationQueryRaw = Object.fromEntries(Object.entries(route.query).filter(([k]) => !isFormKey(k)))
      Object.assign(next, JSON.parse(now) as Record<string, string>)
      void (openFormState.current ? router.push({ query: next }) : router.replace({ query: next }))
    },
  )
  watch(
    inLink,
    (now) => {
      const want = parseForm(query.value)
      const open = openFormState.current
      if (now === JSON.stringify(serializeForm(open))) return
      if (!want) {
        if (open) (open.requestClose ?? (() => closeModal(open.modalId)))()
        return
      }
      if (!registeredForm(want.id)) return
      if (mayOpenForm(want.id)) void (registeredForm(want.id)!.opens === 'page' ? go(want.id, want.input, true) : openForm(want.id, want.input))
      else void router.replace({ query: Object.fromEntries(Object.entries(route.query).filter(([k]) => !isFormKey(k))) })
    },
    { immediate: true },
  )
  onBeforeUnmount(() => {
    if (goToPage === go) goToPage = null
    if (openFormState.current) closeModal(openFormState.current.modalId)
  })
}
