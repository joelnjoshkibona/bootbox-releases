import type { StatusMap } from '@/components/app/status-pill'

/** Approval request as the request endpoints return it: steps already resolved on the server. */
export type RequestStatus = 'draft' | 'submitted' | 'in_review' | 'approved' | 'rejected' | 'canceled'
export type StepState = 'done' | 'current' | 'rejected' | 'waiting' | 'canceled'

export interface ApprovalUser {
  id: string | number
  name: string
  /** Why they can approve: "Branch supervisor at Arusha Branch". */
  why?: string
}

export interface ApprovalDecision {
  /** Name of the approver the decision counts for. */
  by: string
  /** Name of the delegate who acted for them, when acting under a delegation. */
  actedBy?: string | null
  decision: 'approved' | 'rejected'
  comment?: string | null
  at: string | number
}

export interface ApprovalStep {
  name: string
  /** Human rule text: "Any 1: Branch supervisor or Zone manager at Arusha Branch or above". */
  rule: string
  state: StepState
  /** Approvals this step needs (after the short-step rule: never more than the users who can approve it) and has. */
  need: number
  got: number
  /** Approvals configured on the step (shown when it is short). */
  required?: number
  users: ApprovalUser[]
  escalated?: boolean
  short?: boolean
  decisions: ApprovalDecision[]
}

export interface ApprovalRequest {
  id: string | number
  number: string
  status: RequestStatus
  currentStep: number
  steps: ApprovalStep[]
  typeName?: string
  subjectLabel?: string
  /** Set when the signed-in user can act on the current step; `forName` when under a delegation. */
  actingFor?: { self: boolean; forName?: string; until?: string } | null
}

/** What a gated action is about. `meta` is part of the duplicate-open check (format, filters, row count). */
export interface ApprovalSubject {
  type: string
  id: string | number
  label: string
  meta?: string
  /** prefills the request's note (a discount's reason, say); the user may change it before sending. */
  note?: string
}

export interface GatePreviewStep {
  name: string
  users: string[]
  escalated?: boolean
  short?: boolean
}

/** Route preview for "This needs approval": the request type, its effect and who each step would go to. */
export interface GatePreview {
  /** The record's name, as the request will show it. */
  label?: string
  typeName: string
  icon?: string
  effect?: string
  location?: string
  steps: GatePreviewStep[]
}

export type GateCheck = { needed: false } | { needed: true; open?: { number: string; status: RequestStatus } | null; preview: GatePreview }

/** Notification channels. In-app always goes and cannot be switched off. */
export type Channel = 'in_app' | 'email' | 'sms' | 'push'

export interface Delivery {
  channel: Channel
  status: 'sent' | 'skipped' | 'held'
  /** Skip or hold reason, translated: "turned off by them", "quiet hours, sends at 07:00". */
  why?: string
}

/** Request status pill map (prototype RQ_STATUS); labels are i18n keys. */
export const REQUEST_STATUS: StatusMap = {
  draft: { label: 'approvals.status.draft', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground' },
  submitted: { label: 'approvals.status.submitted', cls: 'bg-c3/15 text-foreground', dot: 'bg-c3' },
  in_review: { label: 'approvals.status.in_review', cls: 'bg-warning/15 text-warning', dot: 'bg-warning animate-pulse' },
  approved: { label: 'approvals.status.approved', cls: 'bg-c1/15 text-foreground', dot: 'bg-c1' },
  rejected: { label: 'approvals.status.rejected', cls: 'bg-destructive/10 text-destructive', dot: 'bg-destructive' },
  canceled: { label: 'approvals.status.canceled', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/60' },
}

export const CHANNELS: { key: Channel; icon: string }[] = [
  { key: 'in_app', icon: 'Bell' },
  { key: 'email', icon: 'Mail' },
  { key: 'sms', icon: 'MessageSquare' },
  { key: 'push', icon: 'Smartphone' },
]

export const initials = (name: string): string =>
  name
    .split(' ')
    .filter(Boolean)
    .map((x) => x[0])
    .join('')
    .slice(0, 2)

/** Toggles a channel; in-app always stays, and the result keeps the canonical channel order. */
export function toggleChannel(current: Channel[], key: Channel): Channel[] {
  if (key === 'in_app') return withInApp(current)
  const next = current.includes(key) ? current.filter((c) => c !== key) : [...current, key]
  return withInApp(next)
}

export function withInApp(channels: Channel[]): Channel[] {
  const set = new Set<Channel>([...channels, 'in_app'])
  return CHANNELS.map((c) => c.key).filter((k) => set.has(k))
}

export type AgoLong = { key: 'justNow' } | { key: 'minutes' | 'hours' | 'days'; n: number }

/** Long "x ago" for decisions (prototype agoLong). */
export function agoLong(at: string | number, now = Date.now()): AgoLong {
  const t = typeof at === 'number' ? at : Date.parse(at)
  const s = Math.round((now - t) / 1000)
  if (!Number.isFinite(s) || s < 60) return { key: 'justNow' }
  if (s < 3600) return { key: 'minutes', n: Math.round(s / 60) }
  if (s < 86400) return { key: 'hours', n: Math.round(s / 3600) }
  return { key: 'days', n: Math.round(s / 86400) }
}
