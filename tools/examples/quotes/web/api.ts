import type { ChildParent } from '@/app/modules'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { type ApiLine } from '@/components/app/doc-lines'

/** One quote as the API sends it (/quotes/…). */
export interface QuotesRow {
  uuid: string
  customer: string
  quote_status_id: number
  valid_until: string | null
  notes: string | null
  /** made by the server; the totals are its figures. */
  number: string
  subtotal: string
  tax: string
  total: string
  /** With the record's view (not in the list). */
  lines?: ApiLine[]
  created_at: string | null
  updated_at?: string | null
  creator?: { name: string } | null
  updater?: { name: string } | null
}
export interface QuotesInput {
  customer: string
  quote_status_id?: number
  valid_until?: string | null
  notes?: string | null
  /** sent with the header; `total` is the one the user saw (a cent off is a 409). */
  lines?: Record<string, unknown>[]
  total?: number
}

/** under a parent's child tab the same calls go through its routes (/{parent path}/{uuid}/{tab key}/…). */
export const quotesBase = (parent?: ChildParent) => (parent ? `/${parent.path}/${parent.uuid}/${parent.key}` : '/quotes')

export const quotesApi = {
  listPath: '/quotes/list',
  view: async (uuid: string) => payload<QuotesRow>(await api(`/quotes/${uuid}/view`)),
  create: async (body: QuotesInput, parent?: ChildParent) => payload<QuotesRow>(await api(`${quotesBase(parent)}/create`, { method: 'POST', body })),
  edit: async (uuid: string, body: Partial<QuotesInput>, parent?: ChildParent) => payload<QuotesRow>(await api(`${quotesBase(parent)}/${uuid}/edit`, { method: 'PUT', body })),
  /** Rows per status for the quick tabs: the list's own scope, grouped server side. */
  counts: async () => (await api<{ data?: { data?: { value: number | string; count: number }[] } }>('/list-counts/quotes', { query: { field: 'quote_status_id' } })).data?.data ?? [],
}
