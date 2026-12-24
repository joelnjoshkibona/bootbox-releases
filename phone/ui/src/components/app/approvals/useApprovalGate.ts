import { toast } from '@/components/app/toast'
import { openModal } from '@/app/composables/useModal'
import { reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import ApprovalGate from '@/components/app/approvals/ApprovalGate.vue'
import { REQUEST_STATUS, type ApprovalRequest, type ApprovalSubject, type GateCheck, type GatePreview } from '@/components/app/approvals/types'

export interface ApprovalGateDeps {
  /** Asks the server whether an active workflow applies to `action` for `subject`, and for an open request. */
  check: (action: string, subject: ApprovalSubject) => Promise<GateCheck>
  /** Creates the request. */
  send: (input: { action: string; subject: ApprovalSubject; note: string }) => Promise<ApprovalRequest>
  /** Called with the created request after "Send for approval". */
  onRequested?: (request: ApprovalRequest) => void
}

/**
 * The approval gate: `gate(action, subject, run)` runs `run` directly when no workflow applies; when one does it opens
 * "This needs approval" through the modal host (useModal), and when a request for the same subject is already
 * open it shows that request's number instead of creating a duplicate. `dialog` mirrors what is open (state only).
 */
export function useApprovalGate(deps: ApprovalGateDeps) {
  const { t } = useI18n()
  const dialog = reactive<{ open: boolean; action: string; subject: ApprovalSubject; preview: GatePreview; send: ApprovalGateDeps['send'] }>({
    open: false,
    action: '',
    subject: { type: '', id: '', label: '' },
    preview: { typeName: '', steps: [] },
    send: deps.send,
  })

  async function gate(action: string, subject: ApprovalSubject, run: () => unknown): Promise<void> {
    let res: GateCheck
    try {
      res = await deps.check(action, subject)
    } catch {
      toast(t('approvals.gate.checkFailedTitle'), { description: t('approvals.gate.checkFailedBody'), icon: 'TriangleAlert' })
      return
    }
    if (!res.needed) {
      await run()
      return
    }
    if (res.open) {
      toast(t('approvals.gate.alreadyTitle'), t('approvals.gate.alreadyBody', { no: res.open.number, status: t(REQUEST_STATUS[res.open.status]?.label ?? res.open.status) }), 'Stamp')
      return
    }
    Object.assign(dialog, { open: true, action, subject, preview: res.preview })
    openModal(ApprovalGate, { action, subject, preview: res.preview, send: deps.send, onRequested: deps.onRequested }, { onClose: () => (dialog.open = false) })
  }

  return { gate, dialog }
}
