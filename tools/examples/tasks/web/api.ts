import type { ChildParent } from '@/app/modules'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'

/** One task as the API sends it (/tasks/…). */
export interface TasksRow {
  uuid: string
  name: string
  description: string | null
  task_status_id: number
  due_date: string | null
  assignee_id: number | null
  photo: string | null
  assignee?: Link | null
  location?: Link | null
  created_at: string | null
  updated_at?: string | null
  creator?: { name: string } | null
  updater?: { name: string } | null
  location_id: number
}
/** A related record as the API sends it: RecordLink shows it. */
export interface Link {
  id: number
  uuid: string
  name: string
}
export interface TasksInput {
  name: string
  description?: string | null
  task_status_id?: number
  due_date?: string | null
  assignee_id?: number | null
  photo?: string | null
  location_id: number
}

/** under a parent's child tab the same calls go through its routes (/{parent path}/{uuid}/{tab key}/…). */
export const tasksBase = (parent?: ChildParent) => (parent ? `/${parent.path}/${parent.uuid}/${parent.key}` : '/tasks')

export const tasksApi = {
  listPath: '/tasks/list',
  view: async (uuid: string) => payload<TasksRow>(await api(`/tasks/${uuid}/view`)),
  create: async (body: TasksInput, parent?: ChildParent) => payload<TasksRow>(await api(`${tasksBase(parent)}/create`, { method: 'POST', body })),
  edit: async (uuid: string, body: Partial<TasksInput>, parent?: ChildParent) => payload<TasksRow>(await api(`${tasksBase(parent)}/${uuid}/edit`, { method: 'PUT', body })),
  /** Rows per status for the quick tabs: the list's own scope, grouped server side. */
  counts: async () => (await api<{ data?: { data?: { value: number | string; count: number }[] } }>('/list-counts/tasks', { query: { field: 'task_status_id' } })).data?.data ?? [],
}
