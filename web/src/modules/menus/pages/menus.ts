import type { SortableItem } from '@/components/app/sortable-tree'

/** GET /menus/list-all: one menu row as the API sends it (a tree: children nested). */
export interface MenuRow {
  id: number
  uuid: string
  title: string
  icon: string | null
  url: string | null
  permission: string | string[] | null
  parent_id: number | null
  position: number
  is_active: boolean
  group_label: string | null
  display_mode: Mode | null
  animation: string | null
  children?: MenuRow[]
}

/** The flat list SortableTree works on. */
export interface MenuItem extends SortableItem {
  id: number
  parent_id: number | null
  group_label: string | null
  uuid: string
  title: string
  icon: string
  url: string | null
  perm: string
  active: boolean
  mode: Mode | null
  anim: string
  isParent: boolean
}

export type Mode = 'dropdown' | 'panel' | 'section'

export const MODES: Record<Mode, { icon: string; def: string }> = {
  dropdown: { icon: 'ChevronsUpDown', def: 'stagger' },
  panel: { icon: 'PanelLeftOpen', def: 'slide' },
  section: { icon: 'Heading', def: 'none' },
}
export const ANIMS_FOR: Record<Mode, string[]> = { dropdown: ['stagger', 'fade', 'none'], panel: ['slide', 'fade', 'none'], section: ['none'] }

/** The animation a parent really uses: 'default' (or one its mode does not offer) means the mode's own. */
export const animOf = (mode: Mode, anim: string) => (anim === 'default' || !ANIMS_FOR[mode].includes(anim) ? MODES[mode].def : anim)

const permOf = (p: MenuRow['permission']) => (Array.isArray(p) ? (p[0] ?? '') : (p ?? ''))

/** Parents with their children right after them, as the API tree reads. */
export function flatten(tree: readonly MenuRow[]): MenuItem[] {
  const out: MenuItem[] = []
  const add = (m: MenuRow, parent: number | null) =>
    out.push({
      id: m.id,
      parent_id: parent,
      group_label: parent === null ? null : (m.group_label ?? null),
      uuid: m.uuid,
      title: m.title,
      icon: m.icon ?? 'Circle',
      url: m.url,
      perm: permOf(m.permission),
      active: m.is_active,
      mode: m.display_mode,
      anim: m.animation ?? 'default',
      isParent: m.display_mode !== null || (m.children?.length ?? 0) > 0,
    })
  for (const p of tree) {
    add(p, null)
    for (const c of p.children ?? []) add(c, p.id)
  }
  return out
}

/** Configuration stays on, so nobody locks themselves out (same rule as the API). */
export const isLocked = (m: MenuItem) => m.parent_id === null && m.title === 'Configuration'

export const childrenOf = (items: readonly MenuItem[], id: number) => items.filter((i) => i.parent_id === id)
export const leavesOf = (items: readonly MenuItem[], m: MenuItem) => (m.isParent ? childrenOf(items, m.id) : [m])

/** A role as GET /roles/list returns it (permissions are names). */
export interface RoleRow {
  uuid: string
  name: string
  role_type?: string
  permissions?: string[] | null
  holders_count?: number | null
}
export const holds = (r: RoleRow, perm: string) => !!perm && (r.permissions ?? []).includes(perm)
export const rolesWith = (roles: readonly RoleRow[], perm: string) => roles.filter((r) => holds(r, perm)).map((r) => r.name)
export const rolesSeeing = (roles: readonly RoleRow[], perms: readonly string[]) => roles.filter((r) => perms.some((p) => holds(r, p))).map((r) => r.name)

/**
 * The tree after the gear popup moved `id` under `parent` (null = top level) at `index` inside `group` (the position
 * counts only the rows of that group). Unlike a drag, this may turn a link into a child and back.
 */
export function place(items: readonly MenuItem[], id: number, parent: number | null, group: string | null, index: number): MenuItem[] {
  const item = items.find((i) => i.id === id)
  if (!item) return [...items]
  const moved: MenuItem = { ...item, parent_id: parent, group_label: parent === null ? null : group }
  const rest = items.filter((i) => i.id !== id)
  const tops = rest.filter((i) => i.parent_id === null)
  const kidsOf = (p: number) => rest.filter((i) => i.parent_id === p)
  if (parent === null) tops.splice(Math.max(0, Math.min(index, tops.length)), 0, moved)
  return tops.flatMap((p) => {
    if (p.id !== parent) return [p, ...kidsOf(p.id)]
    const kids = kidsOf(p.id)
    const inGroup = kids.filter((k) => (k.group_label ?? null) === group)
    const before = inGroup[index]
    const at = before ? kids.indexOf(before) : inGroup.length ? kids.indexOf(inGroup[inGroup.length - 1]) + 1 : kids.length
    kids.splice(at, 0, moved)
    return [p, ...kids]
  })
}

/** GET /menus/access-check */
export interface AccessCheck {
  subject: { kind: 'role' | 'user'; uuid: string; name: string; role?: { uuid: string; name: string } | null }
  permissions: string[]
  menus: { uuid: string; visible: boolean }[]
  summary: { visible_top: number; total_top: number }
}
