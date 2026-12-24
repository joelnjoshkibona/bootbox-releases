/** One task note as the list and the form read it (the API's record, or the phone's copy of it). */
export interface TaskNotesRow {
  uuid: string
  title: string
  body: string | null
  task_id: number | string
  task?: Link | null
  version?: number
  updated_at?: string
}
/** A related record as the API sends it: its label. */
export interface Link {
  id: number
  uuid: string
  name: string
}
