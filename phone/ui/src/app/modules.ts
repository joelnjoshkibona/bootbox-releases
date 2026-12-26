import { has } from '@/app/backend'
import type { BackendCapabilities } from '@/app/backend'
import { defineAsyncComponent, type Component } from 'vue'
import type { RouteComponent, RouteRecordRaw } from 'vue-router'
import type { ModuleExtension, SlotFiller, SlotName } from '@/app/extensions'
import { registerForms, type FormDefinition } from '@/app/forms'
import { registerChangeModules } from '@/app/dialogs/changes'
import { DATA_MODE, type DataMode } from '@/app/data'
import type { Reminder } from '@/app/device/reminders'
import type { HealthSource } from '@/app/device/health'

/**
 * a phone module is a folder, src/modules/<name>/, that declares itself in its module.ts with defineModule();
 * the phone has its own modules (only those it shows), under the same keys as the API.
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
  /** Only in development and debug builds (APP_DEBUG=true; never in a release) (the design page). */
  devOnly?: boolean
  /**
   * `false`: an optional platform module this build leaves out, as if its folder were not there (the location trail
   * unless the app sets APP_LOCATION_TRAIL=true). Read from a build-time switch, so a build without it carries none of
   * its pages.
   */
  enabled?: boolean
  /**
   * kit modules this product module stands in for (their keys, e.g. ['Dashboard']), as on the web. Those modules
   * are not loaded: their routes, menu links, tabs, cards and quick adds are gone, and this module's pages take the
   * same addresses (a product's own Home is `{ path: '', name: 'home' }`).
   */
  replaces?: string[]
  /**
   * the module whose page is the app's first screen (an SMS app opens on its conversations). `true`: its route named
   * `home` replaces the platform's Home, its menu group leads the drawer, and Back on it is "press again to leave".
   * The platform's Home says `'fallback'` and is left out when a module claims the first screen. At most one module may.
   */
  home?: true | 'fallback'
  /** Runs once at start-up, before the router: register previews, panels, listeners. */
  setup?: () => void
  /**
   * Its clean-up when someone signs out of this phone, so the next user finds nothing of theirs: what it keeps on
   * the phone outside the data layer (the location trail deletes the trail and stops recording). A failure does not stop
   * the sign-out.
   */
  onSignOut?: () => Promise<unknown>
  /**
   * The data modes it works in; left out, all three. A module that needs the server (Approvals, Users) says
   * ['connected', 'sync'], so an on-the-phone app leaves it out.
   */
  modes?: DataMode[]
  /**
   * Its reminders (B5): the whole plan of one family, asked for when the app opens and comes back to the front. The phone
   * schedules these with Android's alarms and cancels that family's others, so a deleted record leaves no reminder behind.
   * `family` is a short word (`tasks`); each reminder's id starts with `<family>:`.
   */
  reminders?: { family: string; plan: () => Reminder[] | Promise<Reminder[]> }
  /**
   * Its checks on Background health: what can stop its background work with the app closed (a permission, a role,
   * the battery, the maker's auto-start list), each read from its plugin with the action that fixes it.
   */
  health?: HealthSource
  /** Its links in the menu (the drawer), each shown to someone with `perm`; `group` is the drawer's group (default work). */
  menu?: MenuLink[]
  /**
   * Its places in the bottom bar (at most three across all modules, between Home and Alerts), each shown to someone with
   * `perm`. The page's route needs `meta: { tab: true }` (the bar shows on it) and a `name` equal to the tab's `key`.
   */
  tabs?: TabLink[]
  /** Cards on Home (a product's "my work"), above the platform's quick ways in, each shown to someone with `perm`. */
  homeCards?: HomeCard[]
  /**
   * Figures at the top of Home, each shown to someone with `perm`: read on the phone, so they also show without a server.
   * A figure the server counts is the API module's (`dashboard_figures` in its module.json) and shows here by itself.
   */
  homeFigures?: HomeFigureDeclaration[]
  /** The round buttons on Home (four at most, the modules' before the platform's), each shown to someone with `perm`. */
  homeActions?: HomeAction[]
  /**
   * What the round + in the bottom bar can add (the bar shows it when at least one is allowed): a title, an icon and
   * the page that starts it. The page opens its form when it sees `?new=1` (the phone generator writes that in).
   */
  quickAdd?: QuickAdd[]
  /**
   * its record actions, the same keys as its module.json `actions`, with what the phone draws and runs. A
   * record page reads them (useRecordActions); each shows to someone with `{key}.{action}`.
   */
  actions?: Record<string, RecordAction>
  /**
   * this module as a tab on a parent's record page, keyed by the parent module (Tasks): the tab's key (its
   * child routes' segment), the column pointing at the parent, the tab's words, the column a row is named by, the module's
   * list path (its rows open their own record page) and its form sheet (Add, with the parent locked).
   */
  tabOn?: Record<string, ChildTabOn>
  /** What this module changes on other modules' screens, by key (extendModule, src/app/extensions.ts): Users' row, Profile's rows, the sign-in form. */
  extends?: ModuleExtension[]
  /** Components in the phone's named places: `signIn.below` (under the sign-in form), `approvals.subject` (on a request; gets `request`, `subject`). */
  slots?: Partial<Record<SlotName, SlotFiller | SlotFiller[]>>
  /** One screen of another module drawn by this module instead, by its route's name; the rest of that module stays. */
  screens?: Record<string, RouteComponent | (() => Promise<RouteComponent | { default: RouteComponent }>)>
  /**
   * Its forms any screen, or a link, may open with settings (openForm('tasks.create', { lock, prefill, … }), src/app/forms.ts),
   * by mode: `create: { component: () => import('./screens/TasksSheet.vue'), title: 'tasks.new', fixable: { location_id: 'Locations' } }`.
   * A picker of the module's records offers `create` in its create row, its typed text in `nameField` (left out, the
   * column the picker names records by).
   */
  forms?: Record<string, FormDefinition>
  /**
   * The modules this one belongs to, by key (`refreshes: ['Tasks']` for a task's notes): a change to one of its records is
   * announced to them too, so an open task refreshes when a note is saved (app/dialogs/changes.ts). A child tab (`tabOn`)
   * says it already.
   */
  refreshes?: string[]
}

/** one module's tab on a parent's record page. */
export interface ChildTabOn {
  key: string
  via: string
  tab: string
  /** Older: the tab's Swahili (see tabs). */
  tab_sw?: string
  /** The tab's words in each other language, by code. */
  tabs?: Record<string, string>
  labelColumn?: string
  /** Under /:org: '/task-notes' (a row opens '/task-notes/{uuid}'). */
  path: string
  sheet: () => Promise<{ default: Component }>
}

/** The child tabs on `parent`'s record page: every module that declares itself one, in module order. */
export const childTabsOf = (parent: string, mods: ModuleDefinition[] = modules) =>
  mods.flatMap((m) => (m.tabOn?.[parent] ? [{ module: m.key, ...m.tabOn[parent]! }] : []))

/** one declared action as the phone draws it. */
export interface RecordAction {
  /** The words (English, and Swahili when given). */
  label: string
  /** Older: the Swahili (see labels). */
  label_sw?: string
  /** The words in each other language, by code: { sw: 'Hifadhi' }. */
  labels?: Record<string, string>
  icon?: string
  /** A button on the page, or in its More sheet (default more). */
  button?: 'header' | 'more'
  confirm?: boolean
  danger?: boolean
  /** It may wait for approval: never queued offline. */
  approval?: boolean
  /** The workflow status code it moves the record to: shown at once on the phone. */
  status?: string
  /** The workflow statuses it applies from: not offered on a record in another. */
  from?: string[]
  /** it undoes another action's last run (its key): it needs the server, never queued offline. */
  reverses?: string
  /** What it asks for, in an action sheet. */
  fields?: RecordActionField[]
}

/** A field an action asks for (dates and related records are picked from sheets). */
export interface RecordActionField {
  /** The record's column it sets. */
  key: string
  kind: 'text' | 'textarea' | 'number' | 'date' | 'record' | 'option'
  label: string
  /** Older: the Swahili (see labels). */
  label_sw?: string
  /** The words in each other language, by code: { sw: 'Hifadhi' }. */
  labels?: Record<string, string>
  /** For a record: the module it picks from. */
  module?: string
  /** For an option: its choices. */
  options?: { value: string | number; label: string; label_sw?: string; labels?: Record<string, string> }[]
  nullable?: boolean
}

export interface HomeCard {
  /** Unique across modules. */
  key: string
  /** The card: a component, or a dynamic import (loaded when Home opens). */
  component: Component | (() => Promise<Component | { default: Component }>)
  /** Lower first (default 100). */
  order?: number
  perm?: string
}

export interface HomeFigureDeclaration {
  /** Unique across modules. */
  key: string
  /** The words: an i18n key ("Sales today"). */
  label: string
  icon: string
  read: () => Promise<{ value: number | string; hint?: string; trend?: number }>
  /** Lower first (default 100). */
  order?: number
  perm?: string
}

export interface HomeAction {
  key: string
  /** The words: an i18n key, one or two of them ("Sell", "Take payment"). */
  title: string
  icon: string
  /** Under /:org: '/tasks'. */
  path: string
  query?: Record<string, string>
  /** Lower first (default 100). */
  order?: number
  perm?: string
}

export interface QuickAdd {
  key: string
  /** The words: an i18n key ("New task"). */
  title: string
  icon: string
  /** Under /:org: '/tasks'. */
  path: string
  /** Query sent with it (default `{ new: '1' }`). */
  query?: Record<string, string>
  perm?: string
}

export interface TabLink {
  /** The route's name. */
  key: string
  /** The words: an i18n key. */
  title: string
  icon: string
  /** Under /:org: '/tasks'. */
  path: string
  perm?: string
  /** Lower comes first (default 50). */
  order?: number
}

export interface MenuLink {
  key: string
  /** The words: an i18n key. */
  title: string
  icon: string
  /** Under /:org: '/tasks'. */
  path: string
  perm?: string
  group?: string
  /** a number on the link: `badge` stands out (unread), `count` is quiet (how many there are). Read when the drawer opens. */
  badge?: () => number | undefined
  count?: () => number | undefined
}

export function defineModule(definition: ModuleDefinition): ModuleDefinition {
  return definition
}

export type { ModuleExtension, PhoneColumn, ProfileRow, SignInField, SlotFiller, SlotName } from '@/app/extensions'

/** Every module in src/modules/*\/module.ts, in folder order; a repeated key fails loudly. */
export function loadModules(found: Record<string, { default: ModuleDefinition }> = import.meta.glob<{ default: ModuleDefinition }>('../modules/*/module.ts', { eager: true }), mode: DataMode = DATA_MODE): ModuleDefinition[] {
  const seen = new Map<string, string>()
  const modules: ModuleDefinition[] = []
  for (const [path, mod] of Object.entries(found).sort(([a], [b]) => a.localeCompare(b))) {
    const def = mod.default
    if (!def?.key) throw new Error(`${path} must export default defineModule({ key, … })`)
    if (seen.has(def.key)) throw new Error(`Module key ${def.key} is used twice: ${seen.get(def.key)} and ${path}`)
    seen.set(def.key, path)
    // a debug build (APP_DEBUG=true baked in as VITE_DEBUG) loads them too, as it shows the database viewer
    if (def.devOnly && !(import.meta.env.DEV || import.meta.env.VITE_DEBUG === '1')) continue
    if (def.enabled === false) continue
    if (def.modes && !def.modes.includes(mode)) continue
    modules.push(def)
  }
  // a module a product module replaces is left out.
  const replaced = new Set(modules.flatMap((m) => m.replaces ?? []))
  const kept = modules.filter((m) => !replaced.has(m.key))
  // one module may own the first screen; the platform's Home steps aside for it.
  const owners = kept.filter((m) => m.home === true)
  if (owners.length > 1) throw new Error(`Only one module may own the first screen: ${owners.map((m) => m.key).join(', ')}`)
  return owners.length ? kept.filter((m) => m.home !== 'fallback') : kept
}

export const modules = loadModules()
registerForms(modules)
registerChangeModules(modules)

/** the module that owns the first screen, if any. */
export const homeModule: ModuleDefinition | undefined = modules.find((m) => m.home === true)

/** The bottom-bar places the modules declare, in order (TabBar adds Home first and Alerts last). */
export const collectTabs = (mods: ModuleDefinition[]): TabLink[] => mods.flatMap((m) => m.tabs ?? []).sort((a, b) => (a.order ?? 50) - (b.order ?? 50))
/** What the round + offers, in module order. */
export const collectQuickAdds = (mods: ModuleDefinition[]): QuickAdd[] => mods.flatMap((m) => m.quickAdd ?? [])

const inOrder = <T extends { key: string; order?: number }>(what: string, list: T[]): T[] => {
  const twice = list.find((x, i) => list.findIndex((y) => y.key === x.key) !== i)
  if (twice) throw new Error(`${what} ${twice.key} is declared twice`)
  return [...list].sort((a, b) => (a.order ?? 100) - (b.order ?? 100))
}
/** Home's figures and round buttons the modules declare, in order. A repeated key fails loudly. */
export const collectHomeFigures = (mods: ModuleDefinition[] = modules) => inOrder('Home figure', mods.flatMap((m) => m.homeFigures ?? []))
export const collectHomeActions = (mods: ModuleDefinition[] = modules) => inOrder('Home action', mods.flatMap((m) => m.homeActions ?? []))

export const moduleTabs: TabLink[] = collectTabs(modules)

/**
 * a module as users call it, never its key: its menu title (translated), or for one with no screen here (the
 * set-up data a phone keeps, Statuses) the key in words: TaskStatuses → "Task statuses".
 */
export function moduleTitle(key: string, t: (k: string) => string, mods: ModuleDefinition[] = modules): string {
  const title = mods.find((m) => m.key === key)?.menu?.[0]?.title
  if (title) return t(title)
  const words = key.replace(/([a-z0-9])([A-Z])/g, '$1 $2').toLowerCase()
  return words.charAt(0).toUpperCase() + words.slice(1)
}
export const moduleQuickAdds: QuickAdd[] = collectQuickAdds(modules)

/** Whether a module with this key is in this app (in this data mode). */
/** modules that need a backend feature; without it the module is left out (its tab, links and cards), never shown broken. */
const NEEDS: Record<string, keyof BackendCapabilities> = { Notifications: 'notifications', Approvals: 'approvals' }
export const hasModule = (key: string) => modules.some((m) => m.key === key) && (!NEEDS[key] || has(NEEDS[key]))

/** The modules' Home cards, in order, each ready to render with `<component :is>`. A repeated key fails loudly. */
export function collectHomeCards(mods: ModuleDefinition[] = modules): { key: string; component: Component; perm?: string }[] {
  const seen = new Set<string>()
  const out: { key: string; order: number; component: Component; perm?: string }[] = []
  for (const m of mods) {
    for (const c of m.homeCards ?? []) {
      if (seen.has(c.key)) throw new Error(`Home card ${c.key} is declared twice`)
      seen.add(c.key)
      const component = typeof c.component === 'function' && !('setup' in c.component) && !('render' in c.component) ? defineAsyncComponent(c.component as () => Promise<Component>) : (c.component as Component)
      out.push({ key: c.key, order: c.order ?? 100, component, perm: c.perm })
    }
  }
  return out.sort((a, b) => a.order - b.order || a.key.localeCompare(b.key))
}
