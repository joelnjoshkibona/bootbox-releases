import { api } from '@/app/lib/api'

/** What else went into the trash in the same request, by module. */
export interface TrashWith {
  module: string
  module_label: string
  count: number
}

/** One deleted record (GET /trash/list). */
export interface TrashRow {
  module: string
  module_label: string
  uuid: string
  label: string
  deleted_at: string | null
  days_left: number
  warn: boolean
  deleted_by: { id: number; name: string | null } | null
  with: TrashWith[]
}

export interface TrashModule {
  value: string
  label: string
  count: number
}

/** "2 Location Types, 1 Role": what went with a record, as one line. */
export function withText(t: (key: string, values?: Record<string, unknown>, plural?: number) => string, w: TrashWith[]): string {
  return w.map((x) => t('trash.withItem', { n: x.count, module: x.module_label }, x.count)).join(', ')
}

const path = (r: Pick<TrashRow, 'module' | 'uuid'>) => `/trash/${encodeURIComponent(r.module)}/${encodeURIComponent(r.uuid)}`

export const restoreRecord = (r: TrashRow) => api<{ data?: { with?: TrashWith[] } }>(`${path(r)}/restore`, { method: 'POST' })
export const purgeRecord = (r: TrashRow) => api(`${path(r)}/force-delete`, { method: 'DELETE' })
export const emptyTrash = () => api<{ data?: { deleted?: number; kept?: number } }>('/trash/empty', { method: 'DELETE' })
