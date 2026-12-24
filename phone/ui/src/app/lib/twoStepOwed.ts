/**
 * An organization that requires two-step verification holds a user who signed in with a password and has no
 * authenticator app at its setup step, before anything else of it. The server decides (the profile's `two_step_owed`)
 * and enforces it (403 `two_step_required` on the organization's data); the app only follows. With no server (this
 * phone) there is no requirement, and without signal the step cannot be done, so the app works on as before.
 */

/** The name of the setup screen's route. */
export const TWO_STEP_SETUP = 'two-step-setup'

/** The server's code on a request refused while the step is owed. */
export const TWO_STEP_REFUSED = 'two_step_required'

/** Whether the app holds the user at the setup step: the profile says so, there is a server and it can be reached. */
export function owesTwoStep(user: { two_step_owed?: unknown } | null | undefined, where: { onPhone: boolean; offline: boolean }): boolean {
  return !where.onPhone && !where.offline && user?.two_step_owed === true
}

/** Whether an answer is the server refusing the organization's data until the step is done. */
export function isTwoStepRefusal(status: number, json: unknown): boolean {
  return status === 403 && !!json && typeof json === 'object' && (json as { reason?: unknown }).reason === TWO_STEP_REFUSED
}
