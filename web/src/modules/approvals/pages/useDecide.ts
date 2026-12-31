import { ApproveDialog } from '@/components/app/approvals'
import { toast } from '@/components/app/toast'
import { openModal, type ModalHandle } from '@/app/composables/useModal'
import { ApiError } from '@/app/lib/api'
import { useI18n } from 'vue-i18n'
import { approvalsApi, toApprovalRequest, type RequestView } from '@/modules/approvals/pages/approvals'
import { announceChange, moduleKeyOf, moduleOfPath } from '@/app/dialogs/changes'
import { NotSavedYet } from '@/app/lib/held'

/** A request approved and carried out changed its record: what is open of that module refreshes. */
function announceCarriedOut(before: RequestView, after: RequestView): void {
  if (after.status !== 'approved' || after.not_run_reason) return
  const s = after.subject
  const module = (s.path ? moduleOfPath(s.path) : undefined) ?? (s.type ? moduleKeyOf(s.type) : undefined)
  if (!module) return
  announceChange({ module, id: s.id ?? null, change: after.creates || !before.subject.id ? 'created' : 'updated' })
}

/*
 * Approve or reject a request (prototype decide + ApproveDialog): the request is read first, so the dialog shows what is
 * asked and whether the user acts under a delegation; the answer says what happened (approved, moved to the next
 * step, one approval of several, or rejected and the requester told why).
 */
export function useDecide() {
  const { t } = useI18n()

  function said(before: RequestView, after: RequestView, mode: 'approve' | 'reject') {
    if (mode === 'reject') return toast(t('requests.toast.rejected'), t('requests.toast.rejectedBody', { no: after.number, name: after.requester.name }), 'CircleX')
    if (after.status === 'approved' && after.not_run_reason) return toast(t('requests.toast.notRun'), t('requests.toast.notRunBody', { no: after.number, why: after.not_run_reason }), 'TriangleAlert')
    if (after.status === 'approved') return toast(t('requests.toast.approved'), t('requests.toast.approvedBody', { no: after.number, effect: after.type.effect }), 'CircleCheck')
    if (after.current_step > before.current_step) return toast(t('requests.toast.moved', { step: after.steps[after.current_step]?.name ?? '' }), t('requests.toast.movedBody', { no: after.number }), 'CircleCheck')
    const st = after.steps[after.current_step]
    return toast(t('requests.toast.recorded'), t('requests.toast.recordedBody', { n: st ? Math.max(0, st.need - st.got) : 0 }), 'CircleCheck')
  }

  async function decide(uuid: string, mode: 'approve' | 'reject', done: (view: RequestView) => void, known?: RequestView) {
    let before: RequestView
    try {
      before = known ?? (await approvalsApi.view(uuid))
    } catch {
      toast(t('requests.toast.loadFailed'), { tone: 'danger', icon: 'CircleAlert' })
      return
    }
    const m: ModalHandle = openModal(ApproveDialog, {
      mode,
      request: toApprovalRequest(before),
      onConfirm: async (comment: string) => {
        try {
          const after = await approvalsApi.act(uuid, mode, comment)
          m.close()
          said(before, after, mode)
          announceCarriedOut(before, after)
          done(after)
        } catch (e) {
          if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('requests.toast.failed'), { tone: 'danger', icon: 'CircleAlert' })
        }
      },
    })
  }

  return { decide }
}
