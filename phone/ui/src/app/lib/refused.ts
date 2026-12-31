import { NotSavedYet } from '@/app/lib/held'

/**
 * A save the server refuses for a reason of the product's own (a read-only copy, a feature outside the organization's
 * package): 403 `{ reason, message }`. api() hands the message to `apiHooks.onRefused` (app/lib/sayRefused.ts), which shows
 * it, and the save fails with SaveRefused: a NotSavedYet, so a form that knows those stays open and says nothing more.
 */
export class SaveRefused extends NotSavedYet {
  constructor(message: string) {
    super(false, message)
    this.status = 403
  }
}

/** The sentence for the user when the server refuses with a reason; null for any other answer. */
export function refusal(status: number, json: unknown): string | null {
  const said = json as { reason?: unknown; message?: unknown } | null
  if (status !== 403 || typeof said?.reason !== 'string' || !said.reason || said.reason === 'two_step_required') return null
  return typeof said.message === 'string' && said.message ? said.message : null
}
