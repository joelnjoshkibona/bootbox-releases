import { backend } from '@/app/backend'
import { api } from '@/app/lib/api'

/** One thing that depends on the record, as the dialog lists it. */
export interface DeleteDependency {
  label: string
  icon?: string
}

export interface DeleteCheck {
  deps: DeleteDependency[]
  blocking: boolean
  /** The module's key, when deleting this record must wait for an approval. */
  approval?: string
}

interface Relationship {
  name?: string
  label?: string
  count?: number
  message?: string
  icon?: string
  blocking?: boolean
}

interface Envelope<T> {
  status?: boolean
  message?: string
  data?: T
}

/** the backend's own address for a kit module (Pro keeps roles under permission-groups). */
const apiPathOf = (module: string) => backend().modulePaths?.[module] ?? module

/** The confirmation word. Exact match: "yes" or " YES" do not unlock Delete. */
export const CONFIRM_WORD = 'YES'
export const isConfirmed = (typed: string): boolean => typed === CONFIRM_WORD

/**
 * GET /{module}/{uuid}/delete/check: `{ data: { relationships[], can_delete } }`.
 * A relationship marked `blocking: false` is only listed as affected; otherwise `can_delete: false` blocks.
 */
export async function checkDelete(module: string, uuid: string, signal?: AbortSignal): Promise<DeleteCheck> {
  const res = await api<Envelope<{ relationships?: Relationship[]; can_delete?: boolean; approval?: boolean; module?: string }>>(`/${apiPathOf(module)}/${uuid}/delete/check`, { signal })
  if (res?.status === false) throw new Error(res.message || 'Delete check failed')
  const rel = res?.data?.relationships ?? []
  return {
    deps: rel.map((r) => ({ label: r.message || [r.count, r.label ?? r.name].filter((x) => x !== undefined && x !== '').join(' '), icon: r.icon })),
    blocking: res?.data?.can_delete === false && rel.some((r) => r.blocking !== false),
    ...(res?.data?.approval && res.data.module ? { approval: res.data.module } : {}),
  }
}

/** DELETE /{module}/{uuid}/delete. */
export async function deleteRecord(module: string, uuid: string): Promise<void> {
  const res = await api<Envelope<unknown>>(`/${apiPathOf(module)}/${uuid}/delete`, { method: 'DELETE' })
  if (res?.status === false) throw new Error(res.message || 'Delete failed')
}
