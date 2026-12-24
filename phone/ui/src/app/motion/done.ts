import { reactive } from 'vue'

/** One next action on the done moment: its label, what it does, its Lucide icon. */
export type DoneAction = [label: string, run: () => void, icon?: string]

export interface DoneOptions {
  /** What was done: "Order created". */
  title: string
  /** The record's number, shown in mono. */
  ref?: string
  /** One line on what happens next. */
  text?: string
  /** Label and value rows: who, how many, how much. */
  facts?: [string, string][]
  primary?: DoneAction
  secondary?: DoneAction
}

/** the done moment that is open, if any (DoneMoment in App.vue draws it). */
export const doneState = reactive<{ open: DoneOptions | null }>({ open: null })

/**
 * After a write that matters (a record to hand over or act on, a request
 * approved), in place of the toast. Everything else keeps the toast.
 */
export function done(options: DoneOptions) {
  doneState.open = options
}

export function closeDone() {
  doneState.open = null
}
