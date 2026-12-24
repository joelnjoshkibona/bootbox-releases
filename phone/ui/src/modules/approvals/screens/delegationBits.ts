import type { StepState } from '@/components/app/approvals/types'
import type { Delegation, DelegationState } from '@/modules/approvals/pages/approvals'

/**
 * A delegation in the words a user follows it by: Asked (not answered yet), Accepted (it counts now or from its first
 * day), Declined, or Ended (over: its last day passed, or someone ended it).
 */
export type DelegationWord = 'asked' | 'accepted' | 'declined' | 'ended'
const WORD: Record<DelegationState, DelegationWord> = { requested: 'asked', active: 'accepted', upcoming: 'accepted', declined: 'declined', expired: 'ended' }
export const delegationWord = (state: DelegationState): DelegationWord => WORD[state] ?? 'ended'
export const DELEGATION_TONE: Record<DelegationWord, 'warning' | 'success' | 'muted'> = { asked: 'warning', accepted: 'success', declined: 'muted', ended: 'muted' }

/**
 * The Delegations page's two parts: those asked of the user (to them, not over) and their own (from them). `history`, when
 * the user may list delegations, holds their own with the ended and declined ones too; without it their own come from the
 * ones that are not over.
 */
export function splitDelegations(open: Delegation[], me: string, history: Delegation[] | null): { ofMe: Delegation[]; mine: Delegation[] } {
  const ofMe = open.filter((d) => d.to.uuid === me)
  const mine = (history ?? open).filter((d) => d.from.uuid === me)
  return { ofMe, mine }
}

/** Where a request is: "step 2 of 3", the first step not done yet (the last one once all are done). */
export function stepOf(states: StepState[]): { n: number; of: number } {
  const of = states.length
  const done = states.filter((s) => s === 'done').length
  return { n: Math.max(1, Math.min(of, done + 1)), of }
}
