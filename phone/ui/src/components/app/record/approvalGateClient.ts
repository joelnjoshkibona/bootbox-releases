import { approvalGate } from '@/app/data'
import type { ApprovalGateDeps } from '@/components/app/approvals/useApprovalGate'
import type { ApprovalRequest, GateCheck } from '@/components/app/approvals/types'

/** The approval gate's server calls on the phone through the data layer: `data` is the action's fields, used once approved. */
export function approvalGateClient(data: () => Record<string, unknown> = () => ({})): Pick<ApprovalGateDeps, 'check' | 'send'> {
  return {
    check: async (action, subject) => (await approvalGate.check(action, subject)) as GateCheck,
    send: async ({ action, subject, note }) => (await approvalGate.send({ action, subject, note, data: data() })) as ApprovalRequest,
  }
}
