/*
 * Menu tree helpers for the sidebar (prototype parts_shell.js: MENU, MODES, ANIMS, leaves,
 * menuVisibleFor). Menus come from the database (GET /menus/list, `menus` table): a parent has
 * children and no route; a child holds exactly one permission. Nothing here is hard-coded.
 */

export type MenuMode = 'dropdown' | 'panel' | 'section'
export type MenuAnimation = 'default' | 'stagger' | 'fade' | 'slide' | 'none'

export interface MenuNode {
  id: string | number
  /** `menus.title`; `label` is accepted as an alias. */
  title?: string
  label?: string
  /** Lucide icon name. */
  icon?: string
  /** Route path of a leaf (`menus.url`); null/undefined for parents. */
  route?: string | null
  mode?: MenuMode | null
  animation?: MenuAnimation | null
  /** Heading inside a panel (`menus.group_label`). */
  group_label?: string | null
  /** The one permission a leaf needs. Parents carry none. */
  permission?: string | null
  /** `menus.is_active`: false hides it for everyone. */
  visible?: boolean
  /** Small count after the label (forms, members). */
  count?: number | string | null
  /** Warning pill inside a panel (e.g. failed jobs). */
  badge?: number | string | null
  children?: MenuNode[]
}

export interface MenuGroup {
  label: string
  items: MenuNode[]
}

/** Default animation per display mode, and the overrides each mode allows. */
export const MODE_DEFAULT_ANIM: Record<MenuMode, Exclude<MenuAnimation, 'default'>> = { dropdown: 'stagger', panel: 'slide', section: 'none' }
export const ANIMS_FOR: Record<MenuMode, Exclude<MenuAnimation, 'default'>[]> = { dropdown: ['stagger', 'fade', 'none'], panel: ['slide', 'fade', 'none'], section: ['none'] }

export const labelOf = (m: MenuNode): string => m.title ?? m.label ?? ''
export const isParent = (m: MenuNode): boolean => !!m.children?.length || (!m.route && !!m.mode)
export const modeOf = (m: MenuNode): MenuMode => m.mode ?? 'dropdown'

/** The animation a parent actually plays: its override when the mode allows it, else the mode default. */
export function animOf(m: MenuNode): Exclude<MenuAnimation, 'default'> {
  const mode = modeOf(m)
  const a = m.animation
  return !a || a === 'default' || !ANIMS_FOR[mode].includes(a) ? MODE_DEFAULT_ANIM[mode] : a
}

/** Every leaf under a menu (a leaf is its own only leaf). */
export function leaves(m: MenuNode): MenuNode[] {
  return m.children?.length ? m.children.flatMap(leaves) : [m]
}

/** Children grouped by `group_label`, keeping their order (panel and flyout headings). */
export function groupsOf(m: MenuNode, children: MenuNode[] = m.children ?? []): MenuGroup[] {
  const out: MenuGroup[] = []
  for (const c of children) {
    const label = c.group_label ?? ''
    const last = out[out.length - 1]
    if (last && last.label === label) last.items.push(c)
    else out.push({ label, items: [c] })
  }
  return out
}

/**
 * A leaf shows when it is active and either needs no permission or the user holds it.
 * `permissions` undefined means the server already filtered the tree (GET /menus/list is
 * permission-scoped), so only `visible` is checked.
 */
export function leafVisible(leaf: MenuNode, permissions?: readonly string[]): boolean {
  if (leaf.visible === false) return false
  if (!permissions || !leaf.permission) return true
  return permissions.includes(leaf.permission)
}

/** OR rule: a parent shows when ANY child shows; a parent with no visible child is hidden. */
export function menuVisible(m: MenuNode, permissions?: readonly string[]): boolean {
  if (m.visible === false) return false
  if (isParent(m)) return leaves(m).some((l) => l !== m && leafVisible(l, permissions))
  return leafVisible(m, permissions)
}

/** The visible top-level menus, each parent trimmed to its visible children. */
export function visibleMenus(menus: readonly MenuNode[], permissions?: readonly string[]): MenuNode[] {
  return menus
    .filter((m) => menuVisible(m, permissions))
    .map((m) => (isParent(m) ? { ...m, children: (m.children ?? []).filter((c) => leafVisible(c, permissions)) } : m))
}

/** True when `current` is the route or one of its sub-pages (a details page under its list). */
export function routeMatches(route: string | null | undefined, current: string | null | undefined): boolean {
  if (!route || !current) return false
  const strip = (s: string) => s.split(/[?#]/)[0].replace(/\/+$/, '') || '/'
  const r = strip(route)
  const c = strip(current)
  return r === c || (r !== '/' && c.startsWith(`${r}/`))
}

/** The parent whose leaves include the current route. */
export function parentOf(menus: readonly MenuNode[], current: string | null | undefined): MenuNode | undefined {
  return menus.find((m) => isParent(m) && leaves(m).some((l) => routeMatches(l.route, current)))
}

/** The leaf for the current route (longest match wins, so /roles/7 picks /roles over /). */
export function findLeaf(menus: readonly MenuNode[], current: string | null | undefined): MenuNode | undefined {
  return menus
    .flatMap(leaves)
    .filter((l) => routeMatches(l.route, current))
    .sort((a, b) => (b.route?.length ?? 0) - (a.route?.length ?? 0))[0]
}

export function isActive(m: MenuNode, current: string | null | undefined): boolean {
  return isParent(m) ? leaves(m).some((l) => routeMatches(l.route, current)) : routeMatches(m.route, current)
}

/**
 * The route the sidebar marks: the current one, or, on a module that is only a tab on another's
 * pages (an item's images: no menu entry of its own), its parent module's list, so a user never loses their place.
 */
export function sidebarRoute(current: string | undefined, inMenu: boolean, mods: readonly { key: string; path?: string; extraTabs?: readonly { on: string; child?: unknown }[] }[]): string | undefined {
  if (!current || inMenu) return current
  const segment = current.replace(/^\//, '').split('/')[0]
  const mod = mods.find((m) => m.path === segment)
  const parentKey = mod?.extraTabs?.find((x) => x.child)?.on.split('.')[0]
  const parent = parentKey ? mods.find((m) => m.key === parentKey)?.path : undefined
  return parent ? `/${parent}` : current
}

