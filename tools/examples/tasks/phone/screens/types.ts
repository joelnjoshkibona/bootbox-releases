/** One task as the list and the form read it (the API's record, or the phone's copy of it). */
export interface TasksRow {
  uuid: string
  name: string
  description: string | null
  task_status_id: number
  due_date: string | null
  assignee_id: number | string | null
  photo: string | null
  location_id: number | string
  assignee?: Link | null
  location?: Link | null
  version?: number
  updated_at?: string
}
/** A related record as the API sends it: its label. */
export interface Link {
  id: number
  uuid: string
  name: string
}

/** the task workflow's statuses as the module declares them, for phone mode. */
export const STATUSES: import('@/app/lib/workflowStatuses').DeclaredStatus[] = [
  { code: 'open', label: 'Open', label_sw: 'Wazi', tone: 'info', sort_order: 1, is_terminal: false },
  { code: 'doing', label: 'In progress', label_sw: 'Inaendelea', tone: 'live', sort_order: 2, is_terminal: false },
  { code: 'blocked', label: 'Blocked', label_sw: 'Imekwama', tone: 'warn', sort_order: 3, is_terminal: false },
  { code: 'done', label: 'Done', label_sw: 'Imekamilika', tone: 'ok', sort_order: 4, is_terminal: true },
  { code: 'canceled', label: 'Canceled', label_sw: 'Imeghairiwa', tone: 'off', sort_order: 5, is_terminal: true },
]
