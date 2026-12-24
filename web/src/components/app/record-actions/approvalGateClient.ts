import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import type { ApprovalGateDeps } from '@/components/app/approvals/useApprovalGate'
import type { ApprovalRequest, ApprovalSubject, GateCheck } from '@/components/app/approvals/types'

/**
 * The approval gate's server calls: GET /approvals/gate and POST /approvals/gate/requests. `data` is the
 * action's fields, kept on the request and used when it is approved.
 */
export function approvalGateClient(data: () => Record<string, unknown> = () => ({})): Pick<ApprovalGateDeps, 'check' | 'send'> {
  const query = (action: string, s: ApprovalSubject) => new URLSearchParams({ action, subject_type: s.type, subject_id: String(s.id) }).toString()
  return {
    check: async (action, subject) => payload<GateCheck>(await api(`/approvals/gate?${query(action, subject)}`)),
    send: async ({ action, subject, note }) =>
      payload<ApprovalRequest>(await api('/approvals/gate/requests', { method: 'POST', body: { action, subject_type: subject.type, subject_id: subject.id, note, data: data() } })),
  }
}
