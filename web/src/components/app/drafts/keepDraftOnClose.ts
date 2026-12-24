import { reactive } from 'vue'
import { i18n } from '@/app/i18n'
import { toast } from '@/components/app/toast'
import type { FormDraft } from '@/app/composables/useDraft'

export interface KeptDraft {
  /** The draft could not be saved on close: the dialog stays open and says so (AppDialog's closeFailed). */
  failed: boolean
  /** AppDialog's beforeClose: saves the draft at once (quietly when the form goes to its full page, the draft with it); false keeps the dialog open. */
  beforeClose: (reason?: 'close' | 'full-page') => Promise<boolean>
}

/**
 * Every close of a changed form keeps its draft at once: Close, Escape, Back, Open full page, a link that closes the
 * form. A draft kept says "Kept as a draft"; one that could not be saved keeps the form open (AppDialog offers Try
 * again and Close without saving); a form changed back to how it started keeps nothing (FormDraft.flush discards it).
 *
 *   const keep = keepDraftOnClose(draft)
 *   <AppDialog :before-close="keep.beforeClose" :close-failed="keep.failed" …>
 */
export function keepDraftOnClose(draft: FormDraft): KeptDraft {
  const t = (key: string) => (i18n.global as unknown as { t: (k: string) => string }).t(key)
  async function close(quiet: boolean): Promise<boolean> {
    const had = draft.state.value
    await draft.flush()
    if (draft.state.value === 'error') {
      kept.failed = true
      return false
    }
    kept.failed = false
    if (!quiet && draft.state.value === 'saved' && had !== 'idle') toast(t('appDialog.keptAsDraft'), t('appDialog.keptAsDraftHelp'), 'History')
    return true
  }
  const kept: KeptDraft = reactive({ failed: false, beforeClose: (reason?: 'close' | 'full-page') => close(reason === 'full-page') })
  return kept
}
