import type { Component } from 'vue'
import type { ListColumn } from '@/components/app/list-card/types'
import type { ExtraFieldDefinition, ModuleDefinition } from '@/app/modules'

/*
 * Changing another module's screens without editing them: a module declares what it adds to, hides from or reorders
 * on another module's list, form and record page, by key, and those screens read the declarations. Nothing is
 * registered by hand: the declarations sit in the module's own module.ts.
 *
 *   import { extendModule } from '@/app/extensions' // not from @/app/modules, which is loading the modules when a module.ts runs
 *
 *   export default defineModule({
 *     key: 'Badges',
 *     extends: [
 *       extendModule('Users', {
 *         list: { columns: { add: [employeeNumber], hide: ['ids'] }, sort: 'name', actions: { add: [printCard] } },
 *         form: { fields: { add: [employeeNumberField], hide: ['phone'] } },
 *         record: { sections: { add: [idCardSection] }, tabs: { add: [leaveTab] } },
 *       }),
 *     ],
 *   })
 *
 * Every entry has a key; the platform's own entries have keys too, so `hide` and `order` name either. Labels are i18n
 * keys. `permission` and `feature` hide an entry from users without them.
 */

type AnyRow = any // eslint-disable-line @typescript-eslint/no-explicit-any -- rows are any record shape

/** Shown only to users who hold the permission, while the feature is on. */
interface Gated {
  permission?: string
  feature?: string
}

/** A column a module adds to a list: a ListColumn whose label is an i18n key, placed after one of the list's columns. */
export interface DeclaredColumn<Row = AnyRow> extends Omit<ListColumn<Row>, 'label' | 'short'>, Gated {
  label: string
  /** the column it follows (a key of the list's own or another added column); last when left out */
  after?: string
}

/** A button on each row of a list (beside the platform's own, which have keys too: Users' `viewAs`). */
export interface DeclaredRowAction<Row = AnyRow> extends Gated {
  key: string
  /** i18n key: the button's tooltip and, with the row's name, its accessible name */
  label: string
  icon: string
  /** i18n key of its accessible name with the row's `{name}` ("View as {name}"); "<label>: <name>" when left out */
  named?: string
  /** shown on this row only when true */
  shown?: (row: Row) => boolean
  run: (row: Row, list: { refresh: () => void }) => unknown
}

/** A section of a record page's Overview: a component given `record` (what the page loaded) and `record-id`. */
export interface DeclaredSection extends Gated {
  key: string
  component: Component | (() => Promise<Component | { default: Component }>)
  /** the section it follows; last when left out */
  after?: string
}

/** A tab a module adds to another module's record page (the same as ModuleDefinition.extraTabs, by key). */
export interface DeclaredTab {
  key: string
  label: string
  permission?: string
  order?: number
  component: Component | (() => Promise<Component | { default: Component }>)
  child?: { via: string; column?: string }
}

export interface ListExtension {
  columns?: { add?: DeclaredColumn[]; hide?: string[]; order?: string[] }
  sorts?: { add?: { value: string; label: string }[] }
  /** the list's default sort ('name', '-created_at'); the user's own choice still wins */
  sort?: string
  actions?: { add?: DeclaredRowAction[]; hide?: string[] }
}

export interface FormExtension {
  fields?: { add?: Omit<ExtraFieldDefinition, 'on'>[]; hide?: string[] }
}

export interface RecordExtension {
  sections?: { add?: DeclaredSection[]; hide?: string[]; order?: string[] }
  tabs?: { add?: DeclaredTab[] }
}

/** An item a module adds to the shell's account menu or sidebar footer. */
export interface ShellItem extends Gated {
  key: string
  /** i18n key */
  label: string
  icon: string
  /** the item it follows; else the end (before Sign out, in the account menu) */
  after?: string
  /** a path inside the organization ('/badge'), or run something */
  to?: string
  run?: () => unknown
}

/** Something a module puts in the top bar, before How do I: a component (a button, a menu). */
export interface ShellHeaderItem extends Gated {
  key: string
  component: Component | (() => Promise<Component | { default: Component }>)
}

/** What a module changes in the shell (extendModule('Shell', …)). The platform's own items have keys too. */
export interface ShellExtension {
  /** the account menu under the user's picture: `profile`, `twoStep`, `devices`, `notifications`, `drafts`, `jobs`, `apiKeys`, `language`, `signOut` */
  userMenu?: { add?: ShellItem[]; hide?: string[] }
  /** the sidebar's footer: `help`, `design` */
  footer?: { add?: ShellItem[]; hide?: string[] }
  /** the top bar */
  header?: { add?: ShellHeaderItem[] }
}

/** A field a module adds to the sign-in form: its component gets v-model (a string) and `error`. */
export interface SignInField {
  key: string
  component: Component | (() => Promise<Component | { default: Component }>)
}

export interface ModuleExtension extends ShellExtension {
  /** the sign-in form (extendModule('Auth', …)): fields after the password, sent as `extra` and checked by the API's LoginService */
  signIn?: { fields?: { add?: SignInField[] } }
  /** the module whose screens change ('Users'), or 'Shell' */
  module: string
  list?: ListExtension
  form?: FormExtension
  record?: RecordExtension
}

/** What one module changes on another's screens; list the result in its definition's `extends`. */
export function extendModule(module: string, extension: Omit<ModuleExtension, 'module'>): ModuleExtension {
  return { module, ...extension }
}

/** The platform's named places a module can put a component in (ModuleDefinition.slots). */
export type SlotName = 'signIn.brand' | 'signIn.below' | 'record.header' | 'approvals.subject'

type AnyProps = Record<string, any> // eslint-disable-line @typescript-eslint/no-explicit-any -- each place gives its own props

/** A component for a named place, or one drawn only when `when` says so. */
export type SlotFiller = Component | (() => Promise<Component | { default: Component }>) | { component: Component | (() => Promise<Component | { default: Component }>); when?: (props: AnyProps) => boolean }

/** What fills one named place, in module order. */
export function slotFillers(name: SlotName, mods: readonly ModuleDefinition[]): { from: string; component: Component | (() => Promise<Component | { default: Component }>); when?: (props: AnyProps) => boolean }[] {
  return mods.flatMap((m) => {
    const given = m.slots?.[name]
    const list = given === undefined ? [] : Array.isArray(given) ? given : [given]
    return list.map((f) => (typeof f === 'object' && f !== null && 'component' in f ? { from: m.key, component: f.component, when: f.when } : { from: m.key, component: f as Component }))
  })
}

/** Every extension of one module, in module order (a later module's choice wins where two disagree). */
export function extensionsOf(module: string, mods: readonly ModuleDefinition[]): ModuleExtension[] {
  return mods.flatMap((m) => (m.extends ?? []).filter((x) => x.module === module))
}

/** Who may see an entry: the signed-in user's permissions and the product's features. */
export interface Viewer {
  can: (permission: string) => boolean
  feature: (key: string) => boolean
}

const visible = (x: Gated, viewer: Viewer) => (!x.permission || viewer.can(x.permission)) && (!x.feature || viewer.feature(x.feature))

/**
 * Entries in order: the own ones, each added one placed after the entry it names (else last), the hidden ones taken
 * out, then the keys in `order` moved to the front in that order.
 */
export function arrange<T extends { key: string }>(own: readonly T[], added: readonly (T & { after?: string })[], hide: readonly string[], order: readonly string[]): T[] {
  const out: T[] = [...own]
  for (const x of added) {
    if (out.some((o) => o.key === x.key)) throw new Error(`"${x.key}" is already there: an added entry needs a key of its own`)
    const i = x.after ? out.findIndex((o) => o.key === x.after) : -1
    if (i < 0) out.push(x)
    else out.splice(i + 1, 0, x)
  }
  const kept = out.filter((x) => !hide.includes(x.key))
  const first = order.map((k) => kept.find((x) => x.key === k)).filter((x): x is T => !!x)
  return [...first, ...kept.filter((x) => !order.includes(x.key))]
}

export interface DeclaredList<Row> {
  columns: ListColumn<Row>[]
  sorts: { value: string; label: string }[]
  defaultSort: string | undefined
  actions: DeclaredRowAction<Row>[]
}

/** A list's columns, sorts and row actions with the other modules' declarations applied. */
export function declaredList<Row>(
  module: string,
  own: { columns: ListColumn<Row>[]; sorts?: { value: string; label: string }[]; defaultSort?: string; actions?: DeclaredRowAction<Row>[] },
  mods: readonly ModuleDefinition[],
  viewer: Viewer,
  t: (key: string) => string,
): DeclaredList<Row> {
  const ext = extensionsOf(module, mods).map((x) => x.list).filter((x): x is ListExtension => !!x)
  const addedColumns = ext.flatMap((x) => x.columns?.add ?? []).filter((c) => visible(c, viewer)).map((c) => ({ ...c, label: t(c.label) }) as ListColumn<Row> & { after?: string })
  const addedActions = ext.flatMap((x) => x.actions?.add ?? []).filter((a) => visible(a, viewer)) as DeclaredRowAction<Row>[]
  return {
    columns: arrange(own.columns, addedColumns, ext.flatMap((x) => x.columns?.hide ?? []), ext.flatMap((x) => x.columns?.order ?? [])),
    sorts: [...(own.sorts ?? []), ...ext.flatMap((x) => x.sorts?.add ?? []).map((s) => ({ value: s.value, label: t(s.label) }))],
    defaultSort: [...ext].reverse().find((x) => x.sort)?.sort ?? own.defaultSort,
    actions: arrange(own.actions ?? [], addedActions, ext.flatMap((x) => x.actions?.hide ?? []), []),
  }
}

/** The fields other modules hide from one module's forms ('phone'). */
export function hiddenFields(module: string, mods: readonly ModuleDefinition[]): Set<string> {
  return new Set(extensionsOf(module, mods).flatMap((x) => x.form?.fields?.hide ?? []))
}

/** A record page's Overview sections: its own keys and the added sections, arranged; `component` is set on added ones. */
export function declaredSections(module: string, own: readonly string[], mods: readonly ModuleDefinition[], viewer: Viewer): (DeclaredSection | { key: string; component?: undefined })[] {
  const ext = extensionsOf(module, mods).map((x) => x.record?.sections).filter((x) => !!x)
  return arrange(
    own.map((key) => ({ key })),
    ext.flatMap((x) => x?.add ?? []).filter((s) => visible(s, viewer)),
    ext.flatMap((x) => x?.hide ?? []),
    ext.flatMap((x) => x?.order ?? []),
  )
}

/**
 * Declared form fields grouped by the field they follow: `after` names one of the form's own fields (`own`); a field
 * naming none of them, or a hidden one, follows `fallback`. Read with `.get(key) ?? []` after each own field.
 */
export function fieldsByPlace<F extends { key: string; after?: string }>(declared: readonly F[], own: readonly string[], fallback: string, hidden: ReadonlySet<string> = new Set()): Map<string, F[]> {
  const out = new Map<string, F[]>()
  for (const f of declared) {
    if (hidden.has(f.key)) continue
    const at = f.after && own.includes(f.after) && !hidden.has(f.after) ? f.after : fallback
    out.set(at, [...(out.get(at) ?? []), f])
  }
  return out
}

/** The declared fields a new record's form sends: only the ones filled in, so an unused field never reaches the API. */
export function filled(values: Record<string, unknown>): Record<string, unknown> {
  return Object.fromEntries(Object.entries(values).filter(([, v]) => v !== null && v !== undefined && v !== ''))
}

/** The items a module adds to one place in the shell, and the keys hidden there, for the users who may see them. */
export function shellPlace(place: 'userMenu' | 'footer', mods: readonly ModuleDefinition[], viewer: Viewer): { add: ShellItem[]; hide: string[] } {
  const ext = extensionsOf('Shell', mods).map((x) => x[place]).filter((x) => !!x)
  return { add: ext.flatMap((x) => x?.add ?? []).filter((i) => visible(i, viewer)), hide: ext.flatMap((x) => x?.hide ?? []) }
}

/** The top bar's items other modules add, for the users who may see them. */
export function shellHeader(mods: readonly ModuleDefinition[], viewer: Viewer): ShellHeaderItem[] {
  return extensionsOf('Shell', mods).flatMap((x) => x.header?.add ?? []).filter((i) => visible(i, viewer))
}

/** The fields other modules add to the sign-in form, in module order. */
export function signInFields(mods: readonly ModuleDefinition[]): SignInField[] {
  return extensionsOf('Auth', mods).flatMap((x) => x.signIn?.fields?.add ?? [])
}
