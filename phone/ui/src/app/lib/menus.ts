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


/**
 * GET /menus/mine: the menu tree as the API sends it. Leaf routes are organization-relative path
 * segments ('' = Dashboard, 'forms', 'users', …); hidden leaves come back with visible=false so the No access page
 * can still name them.
 */
export interface ApiMenu {
  id: string | number
  title: string
  icon?: string | null
  route?: string | null
  mode?: MenuMode | null
  animation?: MenuAnimation | null
  group_label?: string | null
  permission?: string | null
  permission_title?: string | null
  visible?: boolean
  /** Optional small count (Forms) and warning pill (Queue) shown by the sidebar; not sent yet. */
  count?: number | string | null
  badge?: number | string | null
  children?: ApiMenu[]
}

/**
 * The sidebar tree. Leaf routes become organization-relative paths ('/' for the Dashboard, '/forms', …): the shell
 * matches them against the current path without the organization slug and prefixes the slug when it navigates.
 */
export function toMenuNodes(tree: readonly ApiMenu[]): MenuNode[] {
  return tree.map((m) => {
    const children = m.children?.length ? toMenuNodes(m.children) : undefined
    const leaf = !children && !m.mode
    return {
      id: m.id,
      title: m.title,
      icon: m.icon ?? undefined,
      route: leaf ? `/${m.route ?? ''}` : null,
      mode: m.mode ?? null,
      animation: m.animation ?? null,
      group_label: m.group_label ?? null,
      permission: m.permission ?? null,
      visible: m.visible !== false,
      count: m.count ?? null,
      badge: m.badge ?? null,
      children,
    }
  })
}

export interface MenuLeaf {
  leaf: ApiMenu
  /** The top-level parent, when the leaf sits under one (breadcrumb). */
  parent?: ApiMenu
}

/** Every leaf of the tree with its parent. */
export function allLeaves(tree: readonly ApiMenu[], parent?: ApiMenu): MenuLeaf[] {
  return tree.flatMap((m) => (m.children?.length ? allLeaves(m.children, parent ?? m) : m.mode && !m.route ? [] : [{ leaf: m, parent }]))
}

/** The leaf whose route is this first path segment under /:org ('' is the Dashboard). */
export function findLeafBySegment(tree: readonly ApiMenu[], segment: string): MenuLeaf | undefined {
  return allLeaves(tree).find((l) => (l.leaf.route ?? '') === segment)
}

export type PageAccess = { kind: 'ok'; found: MenuLeaf } | { kind: 'denied'; found: MenuLeaf } | { kind: 'unknown' }

/**
 * What /:org/<segment> should show. Unknown segment → not found. A leaf the user cannot open → No access: the
 * server computed `visible` from the effective permissions, and `can` double-checks the one permission the leaf needs.
 */
export function accessFor(tree: readonly ApiMenu[], segment: string, can: (permission: string) => boolean): PageAccess {
  const found = findLeafBySegment(tree, segment)
  if (!found) return { kind: 'unknown' }
  const { leaf } = found
  const allowed = leaf.visible !== false && (!leaf.permission || can(leaf.permission))
  return allowed ? { kind: 'ok', found } : { kind: 'denied', found }
}

/** True for /acme and /acme/…, not for /acme-two. */
const inOrg = (path: string, slug: string) => path === `/${slug}` || path.startsWith(`/${slug}/`)

/** The first path segment under /:org of a full path ('' for the Dashboard). */
export function segmentOf(path: string, slug: string): string {
  const rest = inOrg(path, slug) ? path.slice(slug.length + 1) : path
  return rest.replace(/^\/+/, '').split(/[/?#]/)[0] ?? ''
}

/** Organization-relative route of a menu leaf → router path ('/' → /acme, '/forms' → /acme/forms). */
export function orgPath(slug: string, route: string): string {
  return !route || route === '/' ? `/${slug}` : `/${slug}${route.startsWith('/') ? route : `/${route}`}`
}

/** The path inside the organization, as the sidebar matches it ('/' for the Dashboard). */
export function relativePath(path: string, slug: string): string {
  const rest = inOrg(path, slug) ? path.slice(slug.length + 1) : path
  return rest === '' ? '/' : rest
}
