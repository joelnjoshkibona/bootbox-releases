import { computed, defineAsyncComponent, markRaw, onBeforeUnmount, reactive, watch, type Component } from 'vue'
import { useRoute, useRouter, type LocationQuery, type LocationQueryRaw } from 'vue-router'
import { api, ApiError } from '@/app/lib/api'
import { closeModal, openModal } from '@/app/composables/useModal'
import { i18n } from '@/app/i18n'
import { useAuthStore } from '@/app/stores/auth'
import { toast } from '@/components/app/toast'

/*
 * a module's form opened with settings (form context), from any screen or from a link:
 *
 *   openForm('locations.create', { lock: { parent_id: arusha.uuid }, title: 'New location under Arusha', after: 'open' })
 *
 *   prefill  filled, can be changed        lock     shown with its value (LockedField), fixed
 *   hide     not shown, its value fixed     disable  shown grayed out, with the reason under it
 *   title    the dialog's title             after    what Save does next: 'stay' (another), 'open' (the new record), 'back'
 *   draft    a draft to resume (its key)
 *
 * A user without the form's permission ('Locations.create'), or viewing as someone, gets a toast and no form.
 * The server checks the context first (GET /<module>/create/check: a lock to a record the user can't see is refused,
 * a toast says so and the plain form opens) and again on save (a locked or hidden field sent with another value is a
 * 422), so editing the link changes nothing. The open form is in the link,
 * `?form=locations.create&lock[parent_id]=<uuid>&hide[…]=…&prefill[…]=…&disable[…]=…&ftitle=…&after=open`:
 * a reload, a copied link, Back and Forward keep it; a link without `form=` closes it (its draft is kept).
 *
 * A module declares its forms in its module.ts (`forms: { create: { component, title } }`); the API module names the
 * fields a form may fix (module.json form_context). The form component gets `context` and reads it through
 * useFormContext (components/app/forms).
 */
export type FormAfter = 'stay' | 'open' | 'back'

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
}

interface RegisteredForm {
  /** '<module path>.<mode>', e.g. 'locations.create': the link's form= value. */
  id: string
  /** The API path its check sits under (/locations/create/check). */
  path: string
  component: Component
  title: string
  permission: string
}

const forms: RegisteredForm[] = []

const asComponent = (c: FormDefinition['component']): Component =>
  typeof c === 'function' && !('setup' in c) && !('render' in c) ? defineAsyncComponent(c as () => Promise<Component>) : (c as Component)

/** modules.ts registers what the modules declared (`path` and `forms`). */
export function registerForms(mods: { key: string; path?: string; forms?: Record<string, FormDefinition> }[]): void {
  forms.splice(0)
  for (const m of mods) {
    if (!m.forms || !m.path) continue
    for (const [mode, def] of Object.entries(m.forms)) forms.push({ id: `${m.path}.${mode}`, path: m.path, component: markRaw(asComponent(def.component)), title: def.title, permission: def.permission ?? `${m.key}.${mode}` })
  }
}

export function registeredForm(id: string): RegisteredForm | undefined {
  return forms.find((f) => f.id === id)
}

export function emptyContext(): FormContext {
  return { prefill: {}, lock: {}, hide: {}, disable: {}, title: '', after: '', draft: '', locked: {}, hidden: {} }
}

/* ---- the open form (one at a time: a form opened from a form replaces it) */

export interface OpenForm {
  id: string
  context: FormContext
  modalId: number
  /** Its host's own close (the draft is kept), registered when it mounts; a link that drops form= uses it. */
  requestClose?: () => void
}
export const openFormState = reactive<{ current: OpenForm | null }>({ current: null })

const tr = (key: string, p: Record<string, unknown> = {}) => (i18n.global as unknown as { t: (k: string, p: Record<string, unknown>) => string }).t(key, p)

/**
 * Whether this user may open the form, asked before it opens: not while viewing as someone, and not without its
 * permission. Says why with a toast. The server asks both again (its check, and the save).
 */
export function mayOpenForm(id: string): boolean {
  const f = registeredForm(id)
  let auth: ReturnType<typeof useAuthStore>
  try {
    auth = useAuthStore()
  } catch {
    return true // outside the app (a unit test with no store)
  }
  if (!f || !auth.profileLoaded) return true
  if (auth.viewAs) toast(tr('forms.readOnly'), tr('forms.readOnlyHelp'), 'Eye')
  else if (f.permission && !auth.can(f.permission)) toast(tr('forms.denied'), tr('forms.deniedHelp'), 'Lock')
  else return true
  return false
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
 * Opens a module's form with its settings ('locations.create'); resolves when the dialog closes. A refused context opens
 * the plain form. `props` go to the form as they are: a caller's own handler (`onCreated`) takes the place of `after`.
 */
export async function openForm(id: string, input: FormContextInput = {}, props: Record<string, unknown> = {}): Promise<unknown> {
  const f = registeredForm(id)
  if (!f) throw new Error(`No form ${id}: declare it in its module.ts (forms)`)
  if (!mayOpenForm(id)) return undefined
  const context = await resolveContext(id, input)
  if (openFormState.current) closeModal(openFormState.current.modalId)
  const entry: OpenForm = { id, context, modalId: 0 }
  const handle = openModal(f.component, { ...props, context }, {
    onClose: () => {
      if (openFormState.current === entry) openFormState.current = null
    },
  })
  entry.modalId = handle.id
  openFormState.current = entry
  return handle.result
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
  if (!id) return null
  const input: FormContextInput = {}
  for (const [key, value] of Object.entries(query)) {
    const m = /^(prefill|lock|hide|disable)\[([^\]]+)\]$/.exec(key)
    if (m && typeof value === 'string') ((input[m[1] as (typeof BAG)[number]] ??= {}) as Record<string, string>)[m[2]] = value
  }
  if (typeof query.ftitle === 'string') input.title = query.ftitle
  if (query.after === 'stay' || query.after === 'open' || query.after === 'back') input.after = query.after
  return { id, input }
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
  const query = computed<LocationQuery>(() => (route.name === 'form-page' ? {} : route.query))
  const inLink = computed(() => JSON.stringify(Object.fromEntries(Object.entries(query.value).filter(([k]) => isFormKey(k)))))
  watch(
    () => JSON.stringify(serializeForm(openFormState.current)),
    (now) => {
      if (now === inLink.value || route.name === 'form-page') return // a form opened from the full page leaves the page's own address alone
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
      if (mayOpenForm(want.id)) void openForm(want.id, want.input)
      else void router.replace({ query: Object.fromEntries(Object.entries(route.query).filter(([k]) => !isFormKey(k))) })
    },
    { immediate: true },
  )
  onBeforeUnmount(() => {
    if (openFormState.current) closeModal(openFormState.current.modalId)
  })
}
