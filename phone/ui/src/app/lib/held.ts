import { ApiError } from '@/app/lib/apiError'

/**
 * A save that waits for approval (the web's app/lib/held.ts, as the phone needs it). The server answers a create or an edit
 * 409 with what it would do and who decides; api() hands that to `apiHooks.onHeld` (app/lib/saveOrAsk.ts), which opens
 * "This needs approval" over the form and sends the same save again with the note. The save itself then fails with
 * NotSavedYet, asked for or not, so the form does not say "Saved". Once asked for, the form's sheet closes and its draft
 * goes: the sheet and the draft on top say how (onAsked in components/ui/Sheet.vue and app/draft/useDraft.ts).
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

type Part = 'sheet' | 'draft'
const parts: Record<Part, (() => void)[]> = { sheet: [], draft: [] }

/** How an open sheet, or an open form's draft, ends once its save was sent for approval; the answer takes it back. */
export function onAsked(part: Part, fn: () => void): () => void {
  parts[part].push(fn)
  return () => {
    const i = parts[part].lastIndexOf(fn)
    if (i >= 0) parts[part].splice(i, 1)
  }
}

/** The form that asked is the one on top: its draft goes, then its sheet. */
export function tellAsked(): void {
  parts.draft.at(-1)?.()
  parts.sheet.at(-1)?.()
}
