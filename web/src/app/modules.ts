import { defineAsyncComponent, type Component } from 'vue'
import type { NavigationGuardWithThis, RouteComponent, RouteRecordRaw } from 'vue-router'
import type { AuthUser } from '@/app/backend/types'
import { registerRecordModules } from '@/app/recordModules'
import { registerForms, type FormDefinition } from '@/app/forms'
import { registerChangeModules } from '@/app/dialogs/changes'
import type { ModuleExtension, SlotFiller, SlotName } from '@/app/extensions'

/**
 * a module is a folder, src/modules/<name>/, that declares itself in its module.ts with defineModule().
 * Nothing about a module is listed anywhere else: the loader below finds every module.ts by glob, and the router,
 * the languages and the related-record links read what the modules declare.
 *
 *   export default defineModule({
 *     key: 'Tasks',                       // the API module's key (its module.json key)
 *     routes,                             // pages under /:org, from ./routes.ts
 *     setup: () => registerRelatedPanel('Tasks', TasksPreview),   // optional one-off wiring
 *   })
 *
 * Its locales sit in locales/<lang>/<namespace>.json (src/app/i18n reads them); its tests in tests/.
 */
export interface ModuleDefinition {
  /** The API module's key (module.json "key"); unique. */
  key: string
  /** Pages inside the organization's frame (/:org/…). */
  routes?: RouteRecordRaw[]
  /** Pages outside the frame (sign-in screens, tools). */
  rootRoutes?: RouteRecordRaw[]
  /** Only in development builds (the design page). */
  devOnly?: boolean
  /**
   * The sidebar's Recent: a few of the module's own records, newest first (the first five of all modules show). Without
   * `permission` they are left out; with nothing to show, or no module that declares it, the sidebar has no Recent.
   *
   *   recent: { permission: 'Tasks.list', items: async () => (await tasksClient().mine()).map((x) => ({ id: x.uuid, title: x.name, to: `/tasks/${x.uuid}` })) }
   */
  recent?: RecentDefinition
  /** Runs once at start-up, before the router: register previews, panels, listeners. */
  setup?: () => void
  /** Cards on the Home page, above the platform's figures. `permission` (e.g. 'Tasks.list') hides the card from users without it. */
  dashboardWidgets?: DashboardWidget[]
  /**
   * kit modules this product module stands in for (their keys, e.g. ['Menus', 'Settings']). Those modules are not
   * loaded: their routes, segments and cards are gone, and this module's pages take the same addresses.
   */
  replaces?: string[]
  /** extra tabs on the Logs page (after the kit's own), e.g. a backend's login history. */
  logsTabs?: LogsTabDefinition[]
  /**
   * the module's own tabs on Settings, between General and the core Notifications and Security tabs, in `order`.
   * The component draws its own cards and gets `read-only` (true when the user cannot edit settings); fields save as
   * they change. Without its `permission` the tab is hidden and a link to it opens General.
   *
   *   settingsTabs: [{ key: 'tasks', label: 'tasks.settings.tab', icon: 'ListChecks', order: 10,
   *                    component: () => import('./pages/TasksSettingsTab.vue') }]
   */
  settingsTabs?: SettingsTabDefinition[]
  /**
   * the URL segment of the module's details page (/:org/<path>/<id>), also used in `?open=<path>/<id>/<tab>`.
   * Needed together with `page`.
   */
  path?: string
  /**
   * What a user needs to open one of the module's records: `{key}.view` when left out, '' for records without one. Asked
   * before the record is, by a button, a RecordLink and `?open=`; the server asks it again.
   */
  permission?: string
  /** i18n key of one record's kind ("Location"), shown above its name in a record dialog. */
  label?: string
  /** the record's tabs, in order (Overview first, History last). A link may open one of them from any module. */
  tabs?: readonly ModuleTab[]
  /**
   * the details page, which draws one tab inside a record dialog when given `embed-id` (and `embed-tab`):
   * it emits `update:embedTab` when it changes its own tab, `tabs` (DetailsTab[], with counts) and `meta` ({ title }).
   * A module with a page has its RecordLinks open the record dialog; without one they keep the side-sheet preview.
   */
  page?: Component | (() => Promise<Component | { default: Component }>)
  /**
   * Tabs this module adds to another module's details page (e.g. a tasks module adds "Tasks" to a location). They sit
   * after the page's own tabs and before History, are hidden without their `permission`, open from `?tab=` and in a
   * record dialog like the page's own. Each one is also named in RecordExtraTabMap, so a wrong page or tab fails the
   * type check:
   *
   *   declare module '@/app/modules' { interface RecordExtraTabMap { 'Locations.tasks': true } }
   *   extraTabs: [{ on: 'Locations.tasks', label: 'tasks.tabs.tasks', permission: 'Tasks.list', order: 10,
   *                 component: () => import('./pages/LocationTasksTab.vue') }]
   *
   * The component gets `record-id` (the record's uuid) and `record` (what the page loaded).
   */
  extraTabs?: ExtraTabDefinition[]
  /**
   * Fields this module adds to another module's record, on its details page and its edit form (e.g. a ward on a
   * location), so that module never names this one. The API module declares the same fields in its module.json
   * ("record_fields"), which validates, saves and sends them with the record.
   *
   *   extraFields: [{ on: 'Locations', key: 'ward_id', label: 'wards.field', feature: 'wards', after: 'address',
   *                   view: (record) => (record.ward as { label: string } | null)?.label,
   *                   component: () => import('./pages/LocationWardField.vue') }]
   */
  extraFields?: ExtraFieldDefinition[]
  /**
   * What this module changes on other modules' lists, forms and record pages, by key (extendModule, src/app/extensions.ts):
   * columns, sorts and row actions; form fields; Overview sections and tabs. Its tabs and fields join `extraTabs` and
   * `extraFields`.
   */
  extends?: ModuleExtension[]
  /**
   * Components this module puts in the platform's named places, where no declaration reaches: `signIn.brand` (the
   * sign-in screen's picture side, in place of the platform's), `signIn.below` (under the sign-in form),
   * `record.header` (under a record page's header; gets `module`, `record`), `approvals.subject` (on a request, under
   * its details; gets `request`, `subject`). `when` draws it only for some (`(props) => props.subject.kind === 'task'`).
   */
  slots?: Partial<Record<SlotName, SlotFiller | SlotFiller[]>>
  /**
   * One page of another module drawn by this module instead, by its route's name (`{ users: () => import('./MyUsersPage.vue') }`):
   * the route keeps its address, menu and links, and the rest of that module stays. A name no route has fails at start-up.
   */
  screens?: Record<string, RouteComponent | (() => Promise<RouteComponent | { default: RouteComponent }>)>
  /**
   * Where a finished sign-in goes, when the user was not heading for a page: a path ('/kilima-retail/tills'), or nothing
   * to leave it to the next module and then the platform (the organization they open every time, else the picker).
   */
  afterSignIn?: (signedIn: { user: AuthUser | null; openOrg: string | null }) => string | null | undefined
  /** Route guards, run after the platform's (sign-in, organization): return a route to send the user elsewhere. */
  guards?: NavigationGuardWithThis<undefined>[]
  /**
   * the record's actions, the same keys as the API module.json's "actions" (which gives their routes, permissions,
   * bulk and approval). The details page places each one (`button`), hides it without its permission, asks first
   * (`confirm`, `danger`) or opens its dialog (`component`), sends it for approval when it needs it, and runs it.
   *
   *   actions: [{ key: 'close', label: 'tasks.actions.close.label', icon: 'CircleCheck', button: 'header', confirm: true, approval: true, bulk: true },
   *             { key: 'reassign', label: 'tasks.actions.reassign.label', icon: 'UserRoundCog', button: 'more',
   *               component: () => import('@/modules/tasks/pages/TasksReassignDialog.vue') }]
   */
  actions?: ActionDefinition[]
  /**
   * the module's forms that open with settings from any screen or a link (openForm, app/forms.ts), by mode, e.g.
   * `forms: { create: { component: () => import('./pages/NewTaskDialog.vue'), title: 'tasks.new' } }` gives
   * openForm('tasks.create', { lock: { project_id } }) and `?form=tasks.create`. Needs `path`; the API module names the
   * fields a form may fix (module.json form_context). A picker's create row opens `create`, its typed text in
   * `nameField` (default 'name'): `forms: { create: { component, title, nameField: 'title' } }`.
   */
  forms?: Record<string, FormDefinition>
  /**
   * The modules this one belongs to, by key (`refreshes: ['Tasks']` for a task's notes): a change to one of its records is
   * announced to them too, so an open task refreshes when a note is saved (app/dialogs/changes.ts). A child tab
   * (extraTabs `child`) says it already.
   */
  refreshes?: string[]
}

/** one declared action of a module's records (ModuleDefinition.actions). */
export interface ActionDefinition {
  /** The action's key (module.json "actions"): its route is POST /{path}/{uuid}/{kebab key}, its permission {Module}.{key}. */
  key: string
  /** i18n key of its label. */
  label: string
  icon?: string
  /** Beside Edit in the page header, or in its More menu. */
  button: 'header' | 'more'
  /** Cannot be undone: red, and YES must be typed. */
  danger?: boolean
  /** Asks "Are you sure" first (an action with a dialog asks there instead). */
  confirm?: boolean
  /** may need approval: it goes through the approval gate. */
  approval?: boolean
  /** Also on the list's bulk bar (no fields there). */
  bulk?: boolean
  /** Default `{Module}.{key}`. */
  permission?: string
  /** i18n key of the toast once it is done ("Submitted"); else "{label} done". */
  done?: string
  /** i18n key of what it does ("The task is marked Done"), said in its confirm dialog. */
  effect?: string
  /**
   * The workflow statuses it applies from, and where the record keeps its status. Not offered
   * on a record in another status (the server refuses it there too). Without it, every status.
   */
  from?: { workflow: string; column: string; codes: readonly string[] }
  /**
   * Its dialog, for an action with fields. It gets `row` and `submit(data)`, which sends the action (through the gate)
   * and rejects with the ApiError for a 422, so the dialog can show the field errors.
   */
  component?: Component | (() => Promise<Component | { default: Component }>)
}

/** the record a child tab belongs to, as its list and form get it. */
export interface ChildParent {
  /** The parent's URL segment (tasks). */
  path: string
  /** The tab's key (notes). */
  key: string
  /** The child's column holding the parent's id. */
  via: string
  /** The parent record's uuid. */
  uuid: string
  /** What the parent is called, shown locked in the child's form. */
  label: string
  /** The child list's column that shows the parent: left out on the tab. */
  column?: string
}

/**
 * Tabs that modules add to other modules' details pages, keyed '<Module>.<tab>' (see ModuleDefinition.extraTabs).
 * The module part must be a module that declared its own tabs (RecordTabMap).
 */
// eslint-disable-next-line @typescript-eslint/no-empty-object-type
export interface RecordExtraTabMap {}
/** '<Module>.<tab>' of a declared extra tab whose module has a details page. */
export type ExtraTabName = Extract<keyof RecordExtraTabMap, `${keyof RecordTabMap & string}.${string}`>

export interface ExtraTabDefinition {
  /** '<Module>.<tab>': the details page it joins and its ?tab= key. */
  on: ExtraTabName
  /** i18n key of the tab's label. */
  label: string
  /** Shown only to users who hold this permission. */
  permission?: string
  /** Lower first among the extra tabs of one page; default 100. */
  order?: number
  /** Gets `record-id` (the uuid) and `record` (the record the page loaded); a child tab gets `parent` instead. */
  component: Component | (() => Promise<Component | { default: Component }>)
  /**
   * the tab is this module's own list scoped to the record (a child tab). Its module.json declares the same tab
   * under "tab_on", which gives the routes /{path}/{uuid}/{key}/…; the component gets `parent` (ChildParent): it lists,
   * creates and deletes through them, with the parent locked in its form.
   *
   *   extraTabs: [{ on: 'Tasks.notes', label: 'taskNotes.tabOn.notes', permission: 'TaskNotes.list',
   *                 child: { via: 'task_id', column: 'task' }, component: () => import('./pages/TaskNotesPage.vue') }]
   */
  child?: { via: string; column?: string }
}

export interface ExtraFieldDefinition {
  /** the module whose record gets the field ('Locations'). */
  on: string
  /** the field's name in the record and in the body the form saves (the API's, e.g. 'ward_id'). */
  key: string
  /** i18n key of its label. */
  label: string
  /** shown only while this feature is on (the profile's features, config/modules.php). */
  feature?: string
  /** the page's own field it follows; the page says which of its fields a declared one may follow. */
  after?: string
  /** what the details page shows, from the record it loaded; empty shows a dash. */
  view: (record: Record<string, unknown>) => string | null | undefined
  /** the form's input: gets v-model (the value), `record` (what the page loaded) and `error`. */
  component: Component | (() => Promise<Component | { default: Component }>)
}

/** one tab of a record; `label` is an i18n key; `permission` hides it from users without it. */
export interface ModuleTab {
  key: string
  label: string
  permission?: string
}

/**
 * each module with record tabs adds itself here, so a wrong tab name fails the type check:
 *
 *   declare module '@/app/modules' { interface RecordTabMap { Locations: 'overview' | 'details' | 'users' | 'history' } }
 */
// eslint-disable-next-line @typescript-eslint/no-empty-object-type
export interface RecordTabMap {}
/** A module key that declared its tabs, or any other key (whose tab is then any string). */
export type RecordModuleKey = keyof RecordTabMap | (string & {})
/** The extra tabs other modules add to module M ('<M>.<tab>' in RecordExtraTabMap). */
export type ExtraTabsOf<M> = M extends string ? (keyof RecordExtraTabMap extends infer K ? (K extends `${M}.${infer T}` ? T : never) : never) : never
export type RecordTabOf<M> = M extends keyof RecordTabMap ? RecordTabMap[M] | ExtraTabsOf<M> : string

export interface SettingsTabDefinition {
  /** The ?tab= value; unique, not one of the core tabs (general, notifications, security). */
  key: string
  /** i18n key of the tab's label. */
  label: string
  /** Lucide icon name. */
  icon?: string
  component: Component | (() => Promise<Component | { default: Component }>)
  /** Shown only to users who hold this permission (Settings.list is needed for the page itself). */
  permission?: string
  /**
   * Who may change what the tab shows: default Settings.edit. A module whose settings live behind its own API and
   * permission names it here (e.g. 'Weighbridge.manage'), so its users can edit the tab without editing the
   * organization's General settings. The lock banner, the disabled fieldset and `read-only` follow it.
   */
  editPermission?: string
  /** the wide layout (1000px instead of 820px), for a tab with a side column. */
  wide?: boolean
  /** Lower first; ties by key. Default 100. */
  order?: number
}

export interface LogsTabDefinition {
  /** The ?tab= value; unique, not one of the kit's (errors, requests, activity, live). */
  key: string
  /** i18n key of the tab's label. */
  label: string
  component: Component | (() => Promise<Component | { default: Component }>)
  /** Shown only to users who hold this permission. */
  permission?: string
}

export interface RecentLink {
  id: string | number
  title: string
  /** Its page inside the organization ('/tasks/<uuid>'). */
  to: string
  /** Accent (a preset key or a #rrggbb) for the dot. */
  accent?: string
}
export interface RecentDefinition {
  permission?: string
  items: () => Promise<RecentLink[]>
}

export interface DashboardWidget {
  /** Unique across modules. */
  key: string
  /** The card: a component, or a dynamic import so it loads only on Home. */
  component: Component | (() => Promise<Component | { default: Component }>)
  /** Lower first; default 100. */
  order?: number
  /** Shown only to users who hold this permission. */
  permission?: string
  /** Shown only while this is true (e.g. the backend has approvals). */
  shown?: () => boolean
}

export function defineModule(definition: ModuleDefinition): ModuleDefinition {
  const ext = definition.extends ?? []
  if (!ext.length) return definition
  // the tabs and fields it adds are the ones the record pages and forms already read
  const tabs = ext.flatMap((x) => (x.record?.tabs?.add ?? []).map(({ key, ...tab }) => ({ ...tab, on: `${x.module}.${key}` as ExtraTabName })))
  const fields = ext.flatMap((x) => (x.form?.fields?.add ?? []).map((f) => ({ ...f, on: x.module })))
  return { ...definition, extraTabs: [...(definition.extraTabs ?? []), ...tabs], extraFields: [...(definition.extraFields ?? []), ...fields] }
}

export type { DeclaredColumn, DeclaredRowAction, DeclaredSection, DeclaredTab, ModuleExtension, ShellHeaderItem, ShellItem, SlotFiller, SlotName } from '@/app/extensions'

/** Every module in src/modules/*\/module.ts, in folder order; a repeated key fails loudly. */
export function loadModules(found: Record<string, { default: ModuleDefinition }> = import.meta.glob<{ default: ModuleDefinition }>('../modules/*/module.ts', { eager: true })): ModuleDefinition[] {
  const seen = new Map<string, string>()
  const modules: ModuleDefinition[] = []
  for (const [path, mod] of Object.entries(found).sort(([a], [b]) => a.localeCompare(b))) {
    const def = mod.default
    if (!def?.key) throw new Error(`${path} must export default defineModule({ key, … })`)
    if (seen.has(def.key)) throw new Error(`Module key ${def.key} is used twice: ${seen.get(def.key)} and ${path}`)
    seen.set(def.key, path)
    if (def.devOnly && !import.meta.env.DEV) continue
    modules.push(def)
  }
  // a module a product module replaces is left out.
  const replaced = new Set(modules.flatMap((m) => m.replaces ?? []))
  return modules.filter((m) => !replaced.has(m.key))
}

export const modules = loadModules()
// the record dialog and RecordLink read the modules' pages from here, without importing every module.
registerRecordModules(modules)
registerForms(modules)
registerChangeModules(modules)

/** The sidebar's Recent for this user, in module order; a module that cannot answer is left out. */
export async function collectRecent(can: (permission: string) => boolean, mods: ModuleDefinition[] = modules): Promise<RecentLink[]> {
  const asked = mods.flatMap((m) => (m.recent && (!m.recent.permission || can(m.recent.permission)) ? [m.recent.items().catch(() => [])] : []))
  return (await Promise.all(asked)).flat().slice(0, 5)
}

/** The modules' Home cards, in order, each ready to render (`<component :is>`). */
export function collectDashboardWidgets(mods: ModuleDefinition[] = modules): { key: string; component: Component; permission?: string; shown?: () => boolean }[] {
  const out: { key: string; order: number; component: Component; permission?: string; shown?: () => boolean }[] = []
  const seen = new Set<string>()
  for (const m of mods) {
    for (const w of m.dashboardWidgets ?? []) {
      if (seen.has(w.key)) throw new Error(`Dashboard widget ${w.key} is declared twice`)
      seen.add(w.key)
      const component = typeof w.component === 'function' && !('setup' in w.component) && !('render' in w.component) ? defineAsyncComponent(w.component as () => Promise<Component>) : (w.component as Component)
      out.push({ key: w.key, order: w.order ?? 100, component, permission: w.permission, shown: w.shown })
    }
  }
  return out.sort((a, b) => a.order - b.order || a.key.localeCompare(b.key))
}

/** the products' extra Logs tabs, ready to render. */
/** the fields other modules add to one module's record (ModuleDefinition.extraFields), in module order. */
export function collectExtraFields(on: string, mods: ModuleDefinition[] = modules): (Omit<ExtraFieldDefinition, 'component'> & { component: Component })[] {
  return mods.flatMap((m) =>
    (m.extraFields ?? [])
      .filter((f) => f.on === on)
      .map((f) => ({ ...f, component: typeof f.component === 'function' && !('setup' in f.component) && !('render' in f.component) ? defineAsyncComponent(f.component as () => Promise<Component>) : (f.component as Component) })),
  )
}

export function collectLogsTabs(mods: ModuleDefinition[] = modules): { key: string; label: string; component: Component; permission?: string }[] {
  const seen = new Set<string>(['errors', 'requests', 'activity', 'live'])
  return mods.flatMap((m) =>
    (m.logsTabs ?? []).map((tab) => {
      if (seen.has(tab.key)) throw new Error(`Logs tab ${tab.key} is declared twice`)
      seen.add(tab.key)
      const component = typeof tab.component === 'function' && !('setup' in tab.component) && !('render' in tab.component) ? defineAsyncComponent(tab.component as () => Promise<Component>) : (tab.component as Component)
      return { key: tab.key, label: tab.label, component, permission: tab.permission }
    }),
  )
}

/** the core Settings tabs; a module's tab may not take one of these keys. */
export const CORE_SETTINGS_TABS = ['general', 'notifications', 'security'] as const

/** the modules' Settings tabs, in order, each ready to render. */
export function collectSettingsTabs(mods: ModuleDefinition[] = modules): { key: string; label: string; icon?: string; component: Component; permission?: string; editPermission?: string; wide: boolean }[] {
  const seen = new Set<string>(CORE_SETTINGS_TABS)
  const out: { key: string; label: string; icon?: string; order: number; component: Component; permission?: string; editPermission?: string; wide: boolean }[] = []
  for (const m of mods) {
    for (const tab of m.settingsTabs ?? []) {
      if (seen.has(tab.key)) throw new Error(`Settings tab ${tab.key} is declared twice or is a core tab`)
      seen.add(tab.key)
      const component = typeof tab.component === 'function' && !('setup' in tab.component) && !('render' in tab.component) ? defineAsyncComponent(tab.component as () => Promise<Component>) : (tab.component as Component)
      out.push({ key: tab.key, label: tab.label, icon: tab.icon, order: tab.order ?? 100, component, permission: tab.permission, editPermission: tab.editPermission, wide: !!tab.wide })
    }
  }
  return out.sort((a, b) => a.order - b.order || a.key.localeCompare(b.key)).map((tab) => ({ key: tab.key, label: tab.label, icon: tab.icon, component: tab.component, permission: tab.permission, editPermission: tab.editPermission, wide: tab.wide }))
}

/** The routes with the pages modules draw instead (ModuleDefinition.screens), by route name; an unknown name fails. */
export function withScreens(routes: RouteRecordRaw[], mods: ModuleDefinition[] = modules): RouteRecordRaw[] {
  const screens = new Map<string, { from: string; component: NonNullable<ModuleDefinition['screens']>[string] }>()
  for (const m of mods) {
    for (const [name, component] of Object.entries(m.screens ?? {})) {
      if (screens.has(name)) throw new Error(`${m.key}: the page "${name}" is already drawn by ${screens.get(name)!.from}`)
      screens.set(name, { from: m.key, component })
    }
  }
  const used = new Set<string>()
  const walk = (list: RouteRecordRaw[]): RouteRecordRaw[] =>
    list.map((r) => {
      const swap = typeof r.name === 'string' ? screens.get(r.name) : undefined
      if (swap) used.add(r.name as string)
      const children = r.children ? { children: walk(r.children) } : {}
      return (swap ? { ...r, component: swap.component, ...children } : { ...r, ...children }) as RouteRecordRaw
    })
  const out = walk(routes)
  for (const [name, s] of screens) if (!used.has(name)) throw new Error(`${s.from}: no page is named "${name}"`)
  return out
}

/** Where a finished sign-in goes by the modules (ModuleDefinition.afterSignIn): the first answer, or null. */
export function afterSignIn(signedIn: { user: AuthUser | null; openOrg: string | null }, mods: ModuleDefinition[] = modules): string | null {
  for (const m of mods) {
    const to = m.afterSignIn?.(signedIn)
    if (to) return to
  }
  return null
}
