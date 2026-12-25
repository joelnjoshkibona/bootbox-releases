import { locationsClient } from '@/modules/locations/pages/lib'
import type { ActivityFetcher } from '@/components/app/module-page/ActivityHistoryCard.vue'
import type { ActivityEntry } from '@/components/app/module-page/types'
import { i18n, intl } from '@/app/i18n'
import { api } from '@/app/lib/api'

type Raw = Record<string, unknown>
type I18nLike = { t: (k: string, p?: object) => string; te: (k: string) => boolean; locale: { value: string } }
const ICON: Record<string, string> = { create: 'CirclePlus', update: 'Pencil', delete: 'Trash2' }

const humanise = (key: string) => key.replace(/_id$/, '').replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase())

/** One row of GET /locations/{uuid}/activity (action, user, created_at, changed_fields_labels) as a history entry. */
export function activityEntry(r: Raw): ActivityEntry {
  const { t, te, locale } = i18n.global as unknown as I18nLike
  const user = (r.user as Raw | undefined) ?? {}
  const action = String(r.action ?? 'update')
  // the API names the fields as the form does, in the reader's language (changed_fields_labels)
  const fields = (r.changed_fields_labels as string[] | undefined) ?? ((r.changed_fields_summary as string[] | undefined) ?? []).map((k) => (te(`locations.fields.${k}`) ? t(`locations.fields.${k}`) : humanise(k)))
  const what = action === 'update' && fields.length ? t('locations.activity.changed', { fields: fields.join(', ') }) : t(`locations.activity.${action}`)
  const when = r.created_at ? new Date(String(r.created_at)).toLocaleString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : ''
  return { icon: ICON[action] ?? 'Pencil', who: String(user.name ?? t('modulePage.system')), what, when }
}

export const locationActivityFetcher: ActivityFetcher = async (endpoint, page, perPage, signal) => {
  // /locations/{key}/activity goes through the Locations client; any other endpoint is asked directly.
  const key = /^\/locations\/([^/]+)\/activity$/.exec(endpoint)?.[1]
  const res: { data?: Raw[]; pagination?: { has_more?: boolean } } = key
    ? await locationsClient().activity(key, page, perPage, signal)
    : await api(endpoint, { query: { page, per_page: perPage }, signal })
  return { entries: (res.data ?? []).map(activityEntry), hasMore: !!res.pagination?.has_more }
}
