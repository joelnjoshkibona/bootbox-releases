import type { InjectionKey } from 'vue'
import type { LeaveGuard } from '@/app/composables/useLeaveGuard'

/*
 * Provided by a record dialog to the details page it draws. A page with staged edits registers its leave guard
 * here, so closing the dialog (Close, Esc, a trail step, Back, Open full page) asks first, as leaving the page does
 *; and the page's header actions go to the dialog's footer (the content's actions on the right).
 */
export interface RecordDialogContext {
  /** The dialog's footer slot for the page's actions (a Teleport target). */
  actionsTo: string
  /** Registers the page's leave guard (null when the page goes). */
  setGuard: (guard: LeaveGuard | null) => void
}

export const RECORD_DIALOG: InjectionKey<RecordDialogContext> = Symbol('record-dialog')
