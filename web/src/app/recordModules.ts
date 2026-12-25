import { defineAsyncComponent, type Component } from 'vue'
import type { ExtraTabDefinition, ModuleDefinition, ModuleTab } from '@/app/modules'

/*
 * the modules that have a details page a record dialog can draw, by key or by their URL segment.
 * modules.ts registers what the modules declared; the record dialog and RecordLink read it here, so they never import
 * the module glob themselves (a module that registers a RecordLink panel would otherwise import itself in a cycle).
 */
export interface RecordModule {
  key: string
  path: string
  label?: string
  tabs: readonly ModuleTab[]
  page: Component
  /** What a user needs to open one of its records; empty: nothing. */
  permission: string
}

/** A tab one module adds to another module's details page, ready to render. */
export interface ExtraTab {
  /** The page's module key. */
  module: string
  key: string
  label: string
  permission?: string
  order: number
  component: Component
  /** The module that declared it. */
  from: string
  /** a child tab's parent link (the page's path, the child's column to the parent, the column to leave out). */
  child?: { path: string; via: string; column?: string }
}

const registered: RecordModule[] = []
const extras: ExtraTab[] = []

const asComponent = (p: ExtraTabDefinition['component']): Component => (typeof p === 'function' && !('setup' in p) && !('render' in p) ? defineAsyncComponent(p as () => Promise<Component>) : (p as Component))

/** The extra tabs the modules declare, checked: a page that exists, a key not used twice on that page. */
function collectExtraTabs(mods: ModuleDefinition[]): ExtraTab[] {
  const out: ExtraTab[] = []
  for (const m of mods) {
    for (const x of m.extraTabs ?? []) {
      const on = String(x.on)
      const dot = on.indexOf('.')
      const page = on.slice(0, dot)
      const key = on.slice(dot + 1)
      if (dot < 1 || !key) throw new Error(`${m.key}: extra tab "${on}" must be '<Module>.<tab>'`)
      const host = mods.find((h) => h.key === page)
      if (!host?.page) throw new Error(`${m.key}: extra tab "${on}" joins ${page}, which has no details page`)
      if ((host.tabs ?? []).some((t) => t.key === key) || out.some((e) => e.module === page && e.key === key)) throw new Error(`${m.key}: tab "${key}" is already on ${page}'s page`)
      out.push({ module: page, key, label: x.label, permission: x.permission, order: x.order ?? 100, component: asComponent(x.component), from: m.key, child: x.child ? { path: host.path ?? '', via: x.child.via, column: x.child.column } : undefined })
    }
  }
  return out.sort((a, b) => a.order - b.order || a.key.localeCompare(b.key))
}

/** A page's own tabs with the extra tabs inserted before History (the kit: Overview first, History last). */
export function withExtraTabs<T extends { key: string }>(own: readonly T[], added: readonly T[]): T[] {
  const i = own.findIndex((t) => t.key === 'history')
  return i < 0 ? [...own, ...added] : [...own.slice(0, i), ...added, ...own.slice(i)]
}

/** The tabs other modules add to this module's details page, in order. */
export function extraTabsOf(key: string | undefined): ExtraTab[] {
  return key ? extras.filter((e) => e.module === key) : []
}

function toRecordModule(m: ModuleDefinition): RecordModule | null {
  if (!m.page || !m.path) return null
  const page = asComponent(m.page)
  const added = extraTabsOf(m.key).map((e) => ({ key: e.key, label: e.label, permission: e.permission }))
  return { key: m.key, path: m.path, label: m.label, tabs: withExtraTabs(m.tabs ?? [], added), page, permission: m.permission ?? `${m.key}.view` }
}

/** Replaces the registered record modules with the ones these modules declare (modules.ts at start-up; tests). */
export function registerRecordModules(mods: ModuleDefinition[]): void {
  extras.splice(0, extras.length, ...collectExtraTabs(mods))
  registered.splice(0, registered.length, ...mods.map(toRecordModule).filter((x): x is RecordModule => x !== null))
}

export function recordModule(key: string): RecordModule | undefined {
  return registered.find((m) => m.key === key)
}

export function recordModuleByPath(path: string): RecordModule | undefined {
  return registered.find((m) => m.path === path)
}

/** Adds one module's page without replacing the others (the Design page's demo). */
export function addRecordModule(m: ModuleDefinition): void {
  const r = toRecordModule(m)
  if (r && !recordModule(r.key)) registered.push(r)
}

/** Adds modules' pages and the tabs they add to each other without replacing the others (the Design page's demo). */
export function addRecordModules(mods: ModuleDefinition[]): void {
  for (const x of collectExtraTabs(mods)) if (!extras.some((e) => e.module === x.module && e.key === x.key)) extras.push(x)
  extras.sort((a, b) => a.order - b.order || a.key.localeCompare(b.key))
  for (const m of mods) {
    const r = toRecordModule(m)
    if (r && !recordModule(r.key)) registered.push(r)
  }
}
