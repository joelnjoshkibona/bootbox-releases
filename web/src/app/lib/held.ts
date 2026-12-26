import { getCurrentScope, onScopeDispose } from 'vue'
import { ApiError } from '@/app/lib/apiError'
import { useModalId } from '@/app/composables/modalScope'

/**
 * A save that waits for approval. The server answers a create or an edit 409 with what it would do and who decides; api()
 * hands that to `apiHooks.onHeld` (components/app/approvals/askToSave.ts), which opens "This needs approval" over the form
 * and sends the same save again with the note once the user asks for it. The save itself then fails with NotSavedYet, asked
 * for or not, so the form that made it does not go on as if it were saved; one that was asked for is told through onAsked:
 * its draft goes (useFormDraft) and it closes (FormHost). A form of your own that is neither calls onAsked itself.
 */
export interface Held {
  approval: true
  /** Tasks.edit, Tasks.create. */
  action: string
  subject_type: string
  /** The record's uuid; null for a new one. */
  subject_id: string | null
  label: string
  open: { number: string; status: string } | null
  preview: { typeName: string; icon?: string; effect?: string; location?: string; steps: { name: string; users: string[]; escalated?: boolean; short?: boolean }[] }
  creates: boolean
  changes: Change[]
  /** A batch or a file to import: the records one request would cover. */
  rows?: CoveredRows
}

/** The records of a request about many: how many, the first ones, and, before it is sent, what was left out and why. */
export interface CoveredRows {
  count: number
  first: { label: string; note?: string | null }[]
  file?: boolean
  left_out?: { label: string; reason: string }[]
  /** Changing the records that exist is asked for after this one. */
  asked_next?: boolean
}

/** One field a save would change, by its name on the form; `was` and `now` are words, null when empty. */
export interface Change {
  label: string
  was: string | null
  now: string | null
}

/** The save became a request (`sent`), or the user closed the question. Nothing was saved. */
export class NotSavedYet extends ApiError {
  constructor(
    public sent: boolean,
    message: string,
  ) {
    super(409, message, { '': [] }) // an empty list: no field of the form is wrong
  }
}

/** Is this the answer of a save that waits? (Any other 409 is the form's to show.) */
export const isHeld = (status: number, data: unknown): data is Held => status === 409 && !!data && typeof data === 'object' && (data as Held).approval === true && Array.isArray((data as Held).changes)

type Asked = Pick<Held, 'action' | 'subject_id'>
const listeners = new Set<{ modal: number; matches: (asked: Asked) => boolean; fn: () => void }>()

/**
 * Calls `fn` when the save of this module's record (null: a new one) was sent for approval, while the component lives.
 * Only the top-most dialog that matches is told: a New location opened from the Parent picker of another New location
 * closes alone, and the form underneath keeps its values and its draft.
 */
export function onAsked(module: string, uuid: () => string | null | undefined, fn: () => void): () => void {
  const listener = {
    modal: useModalId(),
    matches: (asked: Asked) => {
      const id = uuid() ?? null
      return asked.action === `${module}.${id === null ? 'create' : 'edit'}` && asked.subject_id === id
    },
    fn,
  }
  listeners.add(listener)
  const stop = () => void listeners.delete(listener)
  if (getCurrentScope()) onScopeDispose(stop)
  return stop
}

export function tellAsked(asked: Asked): void {
  const matching = [...listeners].filter((l) => l.matches(asked))
  const top = Math.max(0, ...matching.map((l) => l.modal))
  for (const l of matching) if (l.modal === top) l.fn()
}
