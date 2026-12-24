/** One quote as the list and the form read it (the API's record, or the phone's copy of it). */
export interface QuotesRow {
  uuid: string
  customer: string
  quote_status_id: number
  valid_until: string | null
  notes: string | null
  lines?: import('@/components/app/documents/lines').SavedLine[]
  subtotal?: number | string | null
  tax?: number | string | null
  total?: number | string | null
  version?: number
  updated_at?: string
}
/** the quote workflow's statuses as the module declares them, for phone mode. */
export const STATUSES: import('@/app/lib/workflowStatuses').DeclaredStatus[] = [
  { code: 'draft', label: 'Draft', label_sw: 'Rasimu', tone: 'off', sort_order: 1, is_terminal: false },
  { code: 'sent', label: 'Sent', label_sw: 'Imetumwa', tone: 'info', sort_order: 2, is_terminal: false },
  { code: 'accepted', label: 'Accepted', label_sw: 'Imekubaliwa', tone: 'ok', sort_order: 3, is_terminal: true },
]
