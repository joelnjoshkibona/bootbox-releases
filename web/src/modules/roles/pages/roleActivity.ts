import { intl } from '@/app/i18n'
import { rolesClient } from '@/modules/roles/pages/roles'
import type { ActivityFetcher } from '@/components/app/module-page'
import { api } from '@/app/lib/api'
import type { RoleActivityEntry } from '@/modules/roles/pages/roles'

type T = (key: string, params?: Record<string, unknown>) => string

/**
 * History tab feed for a role: GET /roles/{uuid}/activity entries said in words. One permission save is one entry,
 * so it reads "applied Forms.create, Forms.publish and removed Responses.void".
 */
export function roleActivityFetcher(t: T, locale: () => string, roleName: () => string): ActivityFetcher {
  const list = (names: string[]) => (names.length > 3 ? `${names.slice(0, 3).join(', ')} +${names.length - 3}` : names.join(', '))
  const describe = (e: RoleActivityEntry): { icon: string; what: string; detail?: string } => {
    if (e.action === 'create') return { icon: 'CirclePlus', what: t('roles.history.created', { name: roleName() }) }
    if (e.action === 'delete') return { icon: 'Trash2', what: t('roles.history.deleted') }
    const added = e.permissions?.added ?? []
    const removed = e.permissions?.removed ?? []
    if (added.length || removed.length) {
      const what = added.length && removed.length ? t('roles.history.both', { added: list(added), removed: list(removed) }) : added.length ? t('roles.history.applied', { list: list(added) }) : t('roles.history.removed', { list: list(removed) })
      return { icon: 'KeyRound', what, detail: t('roles.history.permissionsDetail', { n: added.length + removed.length }) }
    }
    const f = e.fields ?? []
    if (f.includes('name')) return { icon: 'Pencil', what: t('roles.history.renamed') }
    if (f.includes('description')) return { icon: 'Pencil', what: t('roles.history.describe') }
    if (f.includes('status_id')) return { icon: 'Pencil', what: t('roles.history.status') }
    return { icon: 'Pencil', what: t('roles.history.updated') }
  }
  return async (endpoint, page, perPage, signal) => {
    // /roles/{key}/activity goes through the Roles client.
    const key = /^\/roles\/([^/]+)\/activity$/.exec(endpoint)?.[1]
    const res: { data?: RoleActivityEntry[]; pagination?: { has_more?: boolean } } = key ? await rolesClient().activity(key, page, perPage, signal) : await api(endpoint, { query: { page, per_page: perPage }, signal })
    const entries = (res.data ?? []).map((e) => ({
      ...describe(e),
      who: e.user?.name || t('modulePage.system'),
      when: new Date(e.created_at).toLocaleString(intl(locale()), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }),
    }))
    return { entries, hasMore: !!res.pagination?.has_more }
  }
}
