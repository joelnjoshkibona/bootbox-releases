export interface PermissionItem {
  /** `Module.action`, the string roles hold. */
  name: string
  label: string
  /** Section title; defaults to the part of `name` before the dot. */
  module?: string
  /** The menu this permission opens ("Shows Roles"). */
  menu?: { label: string; icon?: string }
}

export type TriState = 'none' | 'some' | 'all'

export const moduleOf = (p: PermissionItem): string => p.module ?? p.name.split('.')[0]

/** Permissions grouped by module, keeping the order they first appear in. */
export function groupByModule(list: readonly PermissionItem[]): [string, PermissionItem[]][] {
  const out = new Map<string, PermissionItem[]>()
  for (const p of list) {
    const m = moduleOf(p)
    out.set(m, [...(out.get(m) ?? []), p])
  }
  return [...out]
}

export function moduleState(list: readonly PermissionItem[], held: ReadonlySet<string>): TriState {
  const n = list.filter((p) => held.has(p.name)).length
  return n === 0 ? 'none' : n === list.length ? 'all' : 'some'
}
