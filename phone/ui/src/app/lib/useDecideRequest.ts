import { toast } from '@/components/app/toast'
import { ApiError } from '@/app/lib/api'
import { approvalsApi, type RequestView } from '@/modules/approvals/pages/approvals'
import { ref } from 'vue'
import { announceChange, moduleKeyOf, moduleOfPath } from '@/app/dialogs/changes'
import { useI18n } from 'vue-i18n'
import { NotSavedYet } from '@/app/lib/held'

/** A request approved and carried out changed its record: what is open of that module refreshes (app/dialogs/changes.ts). */
function announceCarriedOut(after: RequestView): void {
  if (after.status !== 'approved' || after.not_run_reason) return
  const s = after.subject
  const module = (s.path ? moduleOfPath(s.path) : undefined) ?? (s.type ? moduleKeyOf(s.type) : undefined)
  if (!module) return
  announceChange({ module, id: s.id ?? null, change: after.creates || s.id == null ? 'created' : 'updated' })
}

/**
 * Approve or reject a request (the website's useDecide without its dialog): the same POST /requests/{uuid}/act, and the
 * toast says what happened (approved, moved to the next step, one approval of several, or rejected and the requester
 * told). `step` is the request's current step before the decision, to tell "moved on" from "recorded". Returns the
 * request as it is now, or null when it failed (the toast says why).
 */
export function useDecideRequest() {
  const { t } = useI18n()
  const busy = ref<string | null>(null)

  function said(step: number, after: RequestView, mode: 'approve' | 'reject') {
    if (mode === 'reject') return toast(t('requests.toast.rejected'), t('requests.toast.rejectedBody', { no: after.number, name: after.requester.name }), 'CircleX')
    if (after.status === 'approved' && after.not_run_reason) return toast(t('requests.toast.notRun'), t('requests.toast.notRunBody', { no: after.number, why: after.not_run_reason }), 'TriangleAlert')
    if (after.status === 'approved') return toast(t('requests.toast.approved'), t('requests.toast.approvedBody', { no: after.number, effect: after.type.effect }), 'CircleCheck')
    if (after.current_step > step) return toast(t('requests.toast.moved', { step: after.steps[after.current_step]?.name ?? '' }), t('requests.toast.movedBody', { no: after.number }), 'CircleCheck')
    const st = after.steps[after.current_step]
    return toast(t('requests.toast.recorded'), t('requests.toast.recordedBody', { n: st ? Math.max(0, st.need - st.got) : 0 }), 'CircleCheck')
  }

  async function decide(uuid: string, mode: 'approve' | 'reject', comment: string, step: number): Promise<RequestView | null> {
    if (busy.value) return null
    busy.value = uuid
    try {
      const after = await approvalsApi.act(uuid, mode, comment.trim())
      said(step, after, mode)
      announceCarriedOut(after)
      return after
    } catch (e) {
      if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('requests.toast.failed'), { tone: 'danger', icon: 'CircleAlert' })
      return null
    } finally {
      busy.value = null
    }
  }
  return { decide, busy }
}
