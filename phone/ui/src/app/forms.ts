import { reactive, watch, type Component } from 'vue'
import { useRoute, useRouter, type LocationQuery, type LocationQueryRaw } from 'vue-router'
import { data, DATA_MODE, linkOf, modulePath, type SavedContext } from '@/app/data'
import { backend } from '@/app/backend'
import { ApiError } from '@/app/lib/api'
import { toast } from '@/components/app/toast'

/*
 * A module's form opened with settings, as on the web (web/src/app/forms.ts), drawn in the module's own sheet:
 *
 *   openForm('tasks.create', { lock: { location_id: uuid }, prefill: { due_date }, disable: { name: why }, title, after: 'open' })
 *
 * prefill fills a field; lock shows it fixed (FormField draws a LockedField); hide leaves it out, fixed; disable grays
 * it with why; title is the sheet's; after is what Save does next (stay, open the new record, back). A lock or a hidden
 * value is checked where the data is: connected, by the module's GET /{module}/create/check; on the phone and in
 * sync, it must be a record in the phone's copy. A refused one is a toast and the plain form. The save sends the
 * fixed fields with the record (data.save's context): the API's create checks them again, and in sync the queued
 * create carries them, so the server checks them when it arrives.
 */

export type FormAfter = 'stay' | 'open' | 'back'

export interface FormContextInput {
  prefill?: Record<string, string | number>
  lock?: Record<string, string | number>
  hide?: Record<string, string | number>
  disable?: Record<string, string>
  title?: string
  after?: FormAfter
}

/** One fixed field as it was found: the value to save (an id, or a uuid for a record made on the phone), its uuid and its name. */
export interface FixedField {
  value: string | number
  uuid?: string | null
  label: string
}

/** What a sheet gets: the settings, and the locked and hidden fields as they were found. */
export interface FormContext extends Required<Omit<FormContextInput, 'title' | 'after'>> {
  title: string
  after: FormAfter | ''
  locked: Record<string, FixedField>
  hidden: Record<string, FixedField>
}


export interface FormDefinition {
  /** The module's sheet: takes `open`, `row` (null) and `context`; emits `close` and `saved` (the record). */
  component: () => Promise<Component | { default: Component }>
  /** i18n key of its usual title. */
  title: string
  /** The fields a form may fix, each with the module whose records it holds, or null for a plain value (the API's form_context). */
  fixable?: Record<string, string | null>
}

interface RegisteredForm extends FormDefinition {
  /** '<module path>.<mode>' ('tasks.create'): the link's form= value. */
  id: string
  module: string
}

const forms: RegisteredForm[] = []

/** modules.ts registers what the modules declared (`forms`). */
export function registerForms(mods: { key: string; forms?: Record<string, FormDefinition> }[]): void {
  forms.splice(0)
  for (const m of mods) for (const [mode, def] of Object.entries(m.forms ?? {})) forms.push({ ...def, id: `${modulePath(m.key)}.${mode}`, module: m.key })
}

export const registeredForm = (id: string): RegisteredForm | undefined => forms.find((f) => f.id === id)

export function emptyContext(): FormContext {
  return { prefill: {}, lock: {}, hide: {}, disable: {}, title: '', after: '', locked: {}, hidden: {} }
}

// the words are loaded when a form is opened, not when the modules are (a module.ts is read before the app's words)
const words = () => import('@/app/i18n').then(({ i18n }) => (key: string, p: Record<string, unknown> = {}) => (i18n.global as unknown as { t: (k: string, p: Record<string, unknown>) => string }).t(key, p))
const fieldName = (field: string) => field.replace(/_id$/, '').replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase())
const titleOf = (r: Record<string, unknown>) => String(r.name ?? r.title ?? r.code ?? r.number ?? r.uuid ?? '')

type Fixed = Pick<FormContext, 'locked' | 'hidden'>

/** A fixed field the phone's copy cannot hold. */
class Refused extends Error {}

/** Connected: the backend checks the fixed fields (the kit's API: the module's create/check), or refuses them. */
async function checkOnServer(f: RegisteredForm, lock: Record<string, string | number>, hide: Record<string, string | number>): Promise<Fixed> {
  const check = backend().checkForm
  const asked = (bag: Record<string, string | number>) => Object.fromEntries(Object.entries(bag).map(([k, v]) => [k, { value: v, label: String(v) }]))
  if (!check) return { locked: asked(lock), hidden: asked(hide) }
  return check(f.module, lock, hide)
}

/** On the phone and in sync: each fixed value must be a record in the phone's copy (or a plain value the module allows). */
async function checkOnPhone(f: RegisteredForm, lock: Record<string, string | number>, hide: Record<string, string | number>): Promise<Fixed> {
  const tr = await words()
  const out: Fixed = { locked: {}, hidden: {} }
  for (const [bag, values] of [['locked', lock], ['hidden', hide]] as const) {
    for (const [field, value] of Object.entries(values)) {
      if (!f.fixable || !(field in f.fixable)) throw new Refused(tr('phone.forms.refused'))
      const refers = f.fixable[field]
      if (refers === null) {
        out[bag][field] = { value, label: String(value) }
        continue
      }
      const record = await data.view<Record<string, unknown> & { uuid: string }>(refers, String(value)).catch(() => null)
      if (!record) throw new Refused(tr('phone.forms.notOnPhone', { field: fieldName(field) }))
      out[bag][field] = { value: linkOf(record), uuid: record.uuid, label: titleOf(record) }
    }
  }
  return out
}

/** The settings a sheet gets: what was asked, with the fixed fields as they were found; the plain form when refused. */
export async function resolveContext(id: string, input: FormContextInput): Promise<FormContext> {
  const f = registeredForm(id)
  if (!f) throw new Error(`No form ${id}: declare it in its module.ts (forms)`)
  const lock = input.lock ?? {}
  const hide = input.hide ?? {}
  let fixed: Fixed = { locked: {}, hidden: {} }
  if (Object.keys(lock).length || Object.keys(hide).length) {
    try {
      fixed = DATA_MODE === 'connected' ? await checkOnServer(f, lock, hide) : await checkOnPhone(f, lock, hide)
    } catch (e) {
      const tr = await words()
      toast(e instanceof ApiError || e instanceof Refused ? e.message : tr('phone.forms.refused'), tr('phone.forms.refusedHelp'), 'ShieldAlert')
      return emptyContext()
    }
  }
  return { ...emptyContext(), title: input.title ?? '', after: input.after ?? '', prefill: input.prefill ?? {}, lock, hide, disable: input.disable ?? {}, ...fixed }
}

/* ---- the open form: one at a time, drawn by FormHost in the shell */

export interface OpenForm {
  id: string
  module: string
  component: FormDefinition['component']
  context: FormContext
  props: Record<string, unknown>
  done: (record: unknown) => void
}
export const openFormState = reactive<{ current: OpenForm | null }>({ current: null })

/**
 * Opens a module's form with its settings; resolves with the saved record, or null when it is closed unsaved. A form
 * opened from a form replaces it (its draft is kept, as any closed form's is).
 */
export async function openForm(id: string, input: FormContextInput = {}, props: Record<string, unknown> = {}): Promise<unknown> {
  const f = registeredForm(id)
  if (!f) throw new Error(`No form ${id}: declare it in its module.ts (forms)`)
  const context = await resolveContext(id, input)
  openFormState.current?.done(null)
  return new Promise((done) => {
    openFormState.current = { id, module: f.module, component: f.component, context, props, done }
  })
}

/** The open form closes, with the record it saved or null. */
export function closeForm(record: unknown = null): void {
  const open = openFormState.current
  openFormState.current = null
  open?.done(record)
}

/** What a save sends beside its record: the fixed fields, as they were asked (uuids as the link has them); undefined when none. */
export function savedContext(ctx: FormContext | null | undefined): SavedContext | undefined {
  if (!ctx || (!Object.keys(ctx.lock).length && !Object.keys(ctx.hide).length)) return undefined
  return { lock: ctx.lock, hide: ctx.hide }
}

/**
 * Sets a sheet's fields from its settings when it opens: prefill, then the fixed values (locked and hidden), which win.
 *
 *   applyContext(props.context, { name, due_date, location_id })
 */
export function applyContext(ctx: FormContext | null | undefined, fields: Record<string, { value: unknown }>): void {
  if (!ctx) return
  for (const [k, v] of Object.entries(ctx.prefill)) if (fields[k]) fields[k].value = v
  for (const bag of [ctx.locked, ctx.hidden]) for (const [k, f] of Object.entries(bag)) if (fields[k]) fields[k].value = f.value
}

/* ---- the link: /{org}/tasks?form=tasks.create&lock[location_id]=…&ftitle=…&after=open, the web's shape */

const BAG = ['prefill', 'lock', 'hide', 'disable'] as const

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

/** The link's query for a form and its settings. */
export function serializeForm(id: string, input: FormContextInput): Record<string, string> {
  const q: Record<string, string> = { form: id }
  for (const bag of BAG) for (const [k, v] of Object.entries(input[bag] ?? {})) q[`${bag}[${k}]`] = String(v)
  if (input.title) q.ftitle = input.title
  if (input.after) q.after = input.after
  return q
}

export const isFormKey = (k: string) => k === 'form' || k === 'ftitle' || k === 'after' || /^(prefill|lock|hide|disable)\[/.test(k)

/** A link with form= opens that form (a tapped notification, another screen); the link loses form= once it is open. */
export function useFormLink(): void {
  const route = useRoute()
  const router = useRouter()
  watch(
    () => route.query.form,
    () => {
      const want = parseForm(route.query)
      if (!want || !registeredForm(want.id)) return
      const query: LocationQueryRaw = Object.fromEntries(Object.entries(route.query).filter(([k]) => !isFormKey(k)))
      void router.replace({ query })
      void openForm(want.id, want.input)
    },
    { immediate: true },
  )
}
