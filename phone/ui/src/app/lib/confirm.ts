import { reactive } from 'vue'

/** The little dialog (prototype Confirm / S.dialog): a question, two buttons. `ask()` answers true for the action, false for Cancel. */
export interface ConfirmOptions {
  title: string
  text: string
  action: string
  /** 'destructive' paints the action red. */
  tone?: 'primary' | 'destructive'
  /** The cancel button's words; false has no cancel (a notice). */
  cancel?: string | false
}

export const confirmState = reactive<{ open: boolean; options: ConfirmOptions | null }>({ open: false, options: null })
let resolve: ((v: boolean) => void) | null = null

export function ask(options: ConfirmOptions): Promise<boolean> {
  resolve?.(false)
  confirmState.options = options
  confirmState.open = true
  return new Promise((r) => (resolve = r))
}

export function answer(yes: boolean) {
  confirmState.open = false
  resolve?.(yes)
  resolve = null
}
