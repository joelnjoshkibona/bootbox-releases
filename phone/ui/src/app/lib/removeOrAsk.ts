import { ApiError } from '@/app/lib/api'
import { openModal } from '@/app/composables/useModal'
import { approvalGate, connected, DATA_MODE, dataHooks } from '@/app/data'
import { i18n } from '@/app/i18n'
import { connection } from '@/app/lib/connection'
import { useAuthStore } from '@/app/stores/auth'
import { ApprovalGate } from '@/components/app/approvals'
import { REQUEST_STATUS, type ApprovalRequest, type GateCheck } from '@/components/app/approvals/types'
import { toast } from '@/components/app/toast'

/**
 * Deleting on the phone while it waits for approval: data.remove() then asks for it. The server says so (the profile's
 * list, or a 409 when it was switched on since), "This needs approval" opens with the route and a note, and the delete
 * runs on the server once approved. The caller's `await data.remove()` never comes back then, so no screen says
 * "Deleted" or leaves a record that is still there. Asking needs signal: it is never queued.
 */
const STAY = () => new Promise<never>(() => {})
const isHeld = (e: unknown) => e instanceof ApiError && e.status === 409 && !!(e.data as { approval?: boolean } | null)?.approval

export async function removeOrAsk(module: string, id: string, now: () => Promise<void>): Promise<void> {
  const t = i18n.global.t
  const action = `${module}.delete`
  if (DATA_MODE === 'phone') return now() // no server: nobody to ask
  if (!useAuthStore().waits(action)) {
    try {
      return await now()
    } catch (e) {
      if (!isHeld(e)) throw e
    }
  }
  if (connection.lost) {
    toast(t('phone.record.request'), t('phone.record.needsSignal'), 'WifiOff')
    return STAY()
  }
  const subject = { type: module, id, label: '' }
  let answer: GateCheck
  try {
    answer = (await approvalGate.check(action, subject)) as GateCheck
  } catch (e) {
    toast(t('approvals.gate.checkFailedTitle'), e instanceof Error ? e.message : t('approvals.gate.checkFailedBody'), 'TriangleAlert')
    return STAY()
  }
  if (!answer.needed) return DATA_MODE === 'sync' ? now() : connected.remove(module, id) // switched off since, or the Owner
  if (answer.open) {
    toast(t('approvals.gate.alreadyTitle'), t('approvals.gate.alreadyBody', { no: answer.open.number, status: t(REQUEST_STATUS[answer.open.status]?.label ?? answer.open.status) }), 'Stamp')
    return STAY()
  }
  subject.label = answer.preview.label ?? ''
  openModal(ApprovalGate, {
    action,
    subject,
    preview: answer.preview,
    send: async (input: { action: string; subject: typeof subject; note: string }) => (await approvalGate.send({ ...input, data: {} })) as ApprovalRequest,
    onRequested: () => toast(t('phone.record.sentForApproval'), subject.label, 'Stamp'),
  })
  return STAY()
}

export function startRemoveOrAsk(): void {
  dataHooks.remove = removeOrAsk
}
