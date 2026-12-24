import type { Component } from 'vue'
import type { RouteComponent, RouteRecordRaw } from 'vue-router'
import type { ModuleDefinition } from '@/app/modules'

/*
 * Changing another module's screens without editing them, as on the website (web/src/app/extensions.ts), in the
 * phone's shapes: a module declares what it adds to or hides from another module's screens, by key, in its own
 * module.ts, and those screens read the declarations.
 *
 *   import { extendModule } from '@/app/extensions' // not from @/app/modules, which is loading the modules when a module.ts runs
 *
 *   export default defineModule({
 *     key: 'Badges',
 *     extends: [
 *       extendModule('Users', { list: { columns: { add: [{ key: 'badge', place: 'pill', text: (u) => u.badge }], hide: ['seen'] } } }),
 *       extendModule('Profile', { rows: { add: [{ key: 'card', section: 'account', icon: 'IdCard', title: 'badges.card', to: '/badge' }], hide: ['log'] } }),
 *       extendModule('Auth', { signIn: { fields: { add: [{ key: 'till', component: () => import('./TillField.vue') }] } } }),
 *     ],
 *     slots: { 'approvals.subject': { component: () => import('./TillSummary.vue'), when: (p) => p.subject.kind === 'till' } },
 *     screens: { users: () => import('./StaffScreen.vue') },
 *   })
 *
 * `perm` hides an entry from users without that permission; titles are i18n keys.
 */

type AnyRow = any // eslint-disable-line @typescript-eslint/no-explicit-any -- rows are any record shape
type Lazy = Component | (() => Promise<Component | { default: Component }>)

/**
 * A column of a phone list's row: a part of the line under the name (`line`), or a pill on the right (`pill`).
 * The Users row's own: `contact`, `seen` (line) and `role`, `invited` (pills).
 */
export interface PhoneColumn<Row = AnyRow> {
  key: string
  place: 'line' | 'pill'
  /** its text for this row; empty draws nothing */
  text: (row: Row) => string | number | null | undefined
  tone?: 'primary' | 'muted' | 'warning' | 'success' | 'destructive'
  perm?: string
}

/** The sections of Profile a row can join. */
export type ProfileSection = 'alerts' | 'look' | 'security' | 'thisPhone' | 'account'

/**
 * A row a module adds to Profile, at the end of its section. The platform's rows have keys too: `notifications`,
 * `notificationSettings`, `delegations`, `details`, `password`, `theme`, `language`, `twoStep`, `trustedDevices`, `push`,
 * `lock`, `lockChange`, `lockNow`, `health`, `log`, `version`, `debug`, `design`, `updates`, `bundleReset`, `help`,
 * `licenses`, `switchOrganization`, `signOut`.
 */
export interface ProfileRow {
  key: string
  section: ProfileSection
  icon: string
  /** i18n key */
  title: string
  /** the line under it, worked out when Profile draws */
  sub?: () => string | undefined
  /** a path in the app, or run something */
  to?: string
  run?: () => unknown
  perm?: string
}

/** A field a module adds to the sign-in form: its component gets v-model (a string) and `error`. */
export interface SignInField {
  key: string
  component: Lazy
}

export interface ModuleExtension {
  /** the module whose screens change ('Users', 'Profile', 'Auth') */
  module: string
  list?: { columns?: { add?: PhoneColumn[]; hide?: string[] } }
  rows?: { add?: ProfileRow[]; hide?: string[] }
  signIn?: { fields?: { add?: SignInField[] } }
}

/** What one module changes on another's screens; list the result in its definition's `extends`. */
export function extendModule(module: string, extension: Omit<ModuleExtension, 'module'>): ModuleExtension {
  return { module, ...extension }
}

const extensionsOf = (module: string, mods: readonly ModuleDefinition[]) => mods.flatMap((m) => (m.extends ?? []).filter((x) => x.module === module))
const allowed = (perm: string | undefined, can: (p: string) => boolean) => !perm || can(perm)

/** A list's columns: its own, then the added ones, less the hidden ones, for a user holding `can`. */
export function declaredColumns<Row>(module: string, own: PhoneColumn<Row>[], mods: readonly ModuleDefinition[], can: (p: string) => boolean): PhoneColumn<Row>[] {
  const ext = extensionsOf(module, mods).map((x) => x.list?.columns).filter((x) => !!x)
  const hide = new Set(ext.flatMap((x) => x?.hide ?? []))
  const added = ext.flatMap((x) => x?.add ?? []) as PhoneColumn<Row>[]
  for (const c of added) if (own.some((o) => o.key === c.key)) throw new Error(`"${c.key}" is already a column: an added column needs a key of its own`)
  return [...own, ...added].filter((c) => !hide.has(c.key) && allowed(c.perm, can))
}

/** Profile's added rows and hidden keys, for a user holding `can`. */
export function profileRows(mods: readonly ModuleDefinition[], can: (p: string) => boolean): { add: ProfileRow[]; hide: Set<string> } {
  const ext = extensionsOf('Profile', mods).map((x) => x.rows).filter((x) => !!x)
  return { add: ext.flatMap((x) => x?.add ?? []).filter((r) => allowed(r.perm, can)), hide: new Set(ext.flatMap((x) => x?.hide ?? [])) }
}

/** The fields other modules add to the sign-in form, in module order. */
export function signInFields(mods: readonly ModuleDefinition[]): SignInField[] {
  return extensionsOf('Auth', mods).flatMap((x) => x.signIn?.fields?.add ?? [])
}

/** The named places a module can put a component in on the phone (ModuleDefinition.slots). */
export type SlotName = 'signIn.below' | 'approvals.subject'

type AnyProps = Record<string, any> // eslint-disable-line @typescript-eslint/no-explicit-any -- each place gives its own props

/** A component for a named place, or one drawn only when `when` says so. */
export type SlotFiller = Lazy | { component: Lazy; when?: (props: AnyProps) => boolean }

/** What fills one named place, in module order. */
export function slotFillers(name: SlotName, mods: readonly ModuleDefinition[]): { from: string; component: Lazy; when?: (props: AnyProps) => boolean }[] {
  return mods.flatMap((m) => {
    const given = m.slots?.[name]
    const list = given === undefined ? [] : Array.isArray(given) ? given : [given]
    return list.map((f) => (typeof f === 'object' && f !== null && 'component' in f ? { from: m.key, component: f.component, when: f.when } : { from: m.key, component: f as Lazy }))
  })
}

/** The routes with the screens modules draw instead (ModuleDefinition.screens), by route name; an unknown name fails. */
export function withScreens(routes: RouteRecordRaw[], mods: readonly ModuleDefinition[]): RouteRecordRaw[] {
  const screens = new Map<string, { from: string; component: RouteComponent | (() => Promise<RouteComponent | { default: RouteComponent }>) }>()
  for (const m of mods) {
    for (const [name, component] of Object.entries(m.screens ?? {})) {
      if (screens.has(name)) throw new Error(`${m.key}: the screen "${name}" is already drawn by ${screens.get(name)!.from}`)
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
  for (const [name, s] of screens) if (!used.has(name)) throw new Error(`${s.from}: no screen is named "${name}"`)
  return out
}
