import type { ChildParent } from '@/app/modules'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'

/** One task note as the API sends it (/task-notes/…). */
export interface TaskNotesRow {
  uuid: string
  title: string
  body: string | null
  task_id: number
  task?: Link | null
  created_at: string | null
  updated_at?: string | null
  creator?: { name: string } | null
  updater?: { name: string } | null
}
/** A related record as the API sends it: RecordLink shows it. */
export interface Link {
  id: number
  uuid: string
  name: string
}
export interface TaskNotesInput {
  title: string
  body?: string | null
  task_id: number
}

/** under a parent's child tab the same calls go through its routes (/{parent path}/{uuid}/{tab key}/…). */
export const taskNotesBase = (parent?: ChildParent) => (parent ? `/${parent.path}/${parent.uuid}/${parent.key}` : '/task-notes')

export const taskNotesApi = {
  listPath: '/task-notes/list',
  view: async (uuid: string) => payload<TaskNotesRow>(await api(`/task-notes/${uuid}/view`)),
  create: async (body: TaskNotesInput, parent?: ChildParent) => payload<TaskNotesRow>(await api(`${taskNotesBase(parent)}/create`, { method: 'POST', body })),
  edit: async (uuid: string, body: Partial<TaskNotesInput>, parent?: ChildParent) => payload<TaskNotesRow>(await api(`${taskNotesBase(parent)}/${uuid}/edit`, { method: 'PUT', body })),
}
