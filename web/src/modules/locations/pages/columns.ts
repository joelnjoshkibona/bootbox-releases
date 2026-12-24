import { intl } from '@/app/i18n'
import type { ListColumn } from '@/components/app/list-card'
import type { TreeNode } from '@/app/lib/tree'
import { typeLabel, type UserRow, type TreeRow } from '@/modules/locations/pages/lib'

/*
 * The Locations screens' priority columns (prototype LocationsPage `cols`, LocationPage `ucols`). They are declared once;
 * the card folds them by priority. `t` is the page's translate function so the texts follow the language.
 */
type Translate = (key: string, params?: Record<string, unknown>, plural?: number) => string

/** A visible row of the tree list: the location, its depth, how many children show and whether it only shows as an ancestor of a match. */
export type LocationNode = TreeNode<TreeRow>

/** Left indent of the identity cell per tree level, in px (prototype: depth * 18). */
export const TREE_INDENT = 18

export function locationColumns(t: Translate): ListColumn<LocationNode>[] {
  return [
    { key: 'name', label: t('locations.list.cols.location'), identity: true, priority: 1, min: 260, text: (n) => n.row.name, indent: (n) => n.depth * TREE_INDENT },
    { key: 'type', label: t('locations.list.cols.type'), priority: 4, min: 110, fold: 'meta', text: (n) => typeLabel(n.row.type_code, n.row.type) },
    { key: 'users', label: t('locations.list.cols.users'), priority: 3, min: 120, fold: 'meta', text: (n) => t('locations.list.usersCount', { n: n.row.users_count }, n.row.users_count) },
    { key: 'status', label: t('locations.list.cols.status'), status: true, priority: 2, min: 100, text: (n) => t(`locations.status.${n.row.status}`) },
  ]
}

/** "Mar 2025", or '' when the user has no start date. */
export function sinceMonth(iso: string | null | undefined, locale: string): string {
  if (!iso) return ''
  const d = new Date(iso)
  return Number.isNaN(d.getTime()) ? '' : d.toLocaleDateString(intl(locale), { month: 'short', year: 'numeric' })
}

/** "+2 granted −1 denied", or '' when the assignment has no overrides. */
export function overridesText(a: Pick<UserRow, 'granted' | 'denied'>, t: Translate): string {
  return [a.granted.length ? t('locations.users.granted', { n: a.granted.length }) : '', a.denied.length ? t('locations.users.denied', { n: a.denied.length }) : ''].filter(Boolean).join(' ')
}

const rolesHere = (a: UserRow) => a.roles_here.map((r) => r.name).join(', ')

export function usersColumns(t: Translate, locale: string): ListColumn<UserRow>[] {
  return [
    { key: 'user', label: t('locations.users.cols.user'), identity: true, priority: 1, min: 220, text: (a) => a.user.name },
    { key: 'main', label: t('locations.users.cols.mainRole'), priority: 4, min: 100, fold: 'badge', text: (a) => a.main_role?.name ?? '', variant: () => 'secondary' },
    { key: 'roles', label: t('locations.users.cols.rolesHere'), priority: 2, min: 180, fold: 'meta', text: (a) => rolesHere(a) || t('locations.users.noRolesHere') },
    { key: 'ov', label: t('locations.users.cols.overrides'), priority: 3, min: 140, fold: 'meta', text: (a) => overridesText(a, t) },
    { key: 'since', label: t('locations.users.cols.since'), priority: 5, min: 100, fold: 'meta', muted: true, text: (a) => (a.since ? t('locations.users.since', { date: sinceMonth(a.since, locale) }) : '') },
  ]
}

