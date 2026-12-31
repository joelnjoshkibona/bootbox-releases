import type { ApprovalRequest, Channel, Delivery, RequestStatus, StepState } from '@/components/app/approvals'
import { api } from '@/app/lib/api'
import type { Change, CoveredRows } from '@/app/lib/held'
import { payload } from '@/app/lib/payload'
import type { ContextBody } from '@/app/forms'

/*
 * The approvals API : requests and their resolved steps,
 * the workflows (request types) and delegations. The request page's step timeline is the library's ApprovalSteps, so
 * `toApprovalRequest` turns the server's RequestView into its model.
 */
export interface RequestUser {
  uuid: string
  name: string
  initials?: string
}

export interface RequestDecision {
  by: RequestUser
  acted_by: RequestUser | null
  decision: 'approved' | 'rejected'
  comment: string | null
  at: string
  override?: boolean
}

export interface RequestStep {
  name: string
  rule: string
  state: StepState
  required: number
  need: number
  got: number
  escalated: boolean
  short: boolean
  users: { uuid: string; name: string; why: string }[]
  decisions: RequestDecision[]
}

/** What a request is about; `kind` and `ref` open the record (task, quote, note…) once its module exists. */
export interface RequestSubject {
  type?: string
  id?: string | number
  kind: string
  ref: string
  label: string
  /** Where the record opens in the organization, when the module that asked registered a page for it. */
  path?: string | null
}

export interface RequestView {
  uuid: string
  number: string
  status: RequestStatus
  /** Approved, but the action no longer applied by then: why. Null when it ran. */
  not_run_reason?: string | null
  /** What a create or an edit would save, each field by its name on the form; null for any other action. */
  changes?: Change[] | null
  creates?: boolean
  /** A batch's or a file's records, and once approved what came of them (`run`: its page, for the one who asked); null for one record. */
  rows?: (CoveredRows & { run: string | null; outcome: { status: string; done: number; not_done: number; error: string | null } | null; next: { uuid: string; number: string } | null }) | null
  type: { uuid: string; name: string; code: string; icon: string; effect: string }
  subject: RequestSubject
  requester: RequestUser
  location: { uuid: string; name: string } | null
  note: string | null
  created_at: string
  current_step: number
  steps: RequestStep[]
  acting_for: null | { self: true } | { self: false; for: RequestUser; until: string }
  can_complete: boolean
  can_cancel: boolean
  can_remind: boolean
}

export interface RequestRow {
  uuid: string
  number: string
  status: RequestStatus
  type: { uuid: string; name: string; code: string; icon: string }
  /** `path`: the record's page under /{org}/ ("tasks/<uuid>"), null when it has none. */
  subject: { kind: string; ref: string; label: string; id?: string | number; path?: string | null }
  requester: RequestUser
  location: { uuid: string; name: string } | null
  note: string | null
  created_at: string
  current_step: number
  step_states: StepState[]
  can_act: boolean
}

export type InboxScope = 'waiting' | 'mine' | 'all'
export interface InboxExtra {
  counts?: { waiting: number; mine: number }
  see_all?: boolean
}

export type NotifyEvent = 'waiting' | 'remind' | 'escalate' | 'decision'
export interface NotificationGroup {
  at: string
  event: NotifyEvent
  to: RequestUser
  step: string | null
  items: Delivery[]
}
export interface NotificationsLog {
  groups: NotificationGroup[]
  next_reminder: null | { done: true; max: number } | { done: false; in_hours: number; n: number; max: number }
}

export type ApproverKind = 'role' | 'main' | 'perm' | 'user'
export interface Approver {
  kind: ApproverKind
  id: string
  label: string
}
export interface WorkflowNotify {
  channels: Channel[]
  events: Record<NotifyEvent, boolean>
  remind_hours: number
  remind_max: number
}
export interface WorkflowStep {
  uuid?: string
  name: string
  approvers: Approver[]
  combinator: 'or' | 'and'
  required: number
  notify: null | { channels: Channel[]; required: boolean }
  capacity?: { n: number; min: number; ok: boolean }
}
export interface Workflow {
  uuid?: string
  name: string
  code: string
  icon?: string
  description: string
  active: boolean
  scope: 'all' | 'location'
  open_count?: number
  can_be_met?: boolean
  notify: WorkflowNotify
  steps: WorkflowStep[]
}
/** An action that can wait for approval (GET /request-types/actions), with the organization's workflow for it, if it has one. */
export interface WorkflowAction {
  code: string
  module: string
  module_title: string
  /** Creating, changing or deleting the module's records are named the same for every module; anything else is an action of its own. */
  kind: 'create' | 'edit' | 'delete' | 'action'
  /** Who may do it while it does not wait: holders of this permission. */
  permission: string
  workflow: Workflow | null
  label: string
  icon: string
  effect: string
}
export interface ApproverGroup {
  group: string
  options: Approver[]
}
export interface StepPreview {
  users: { uuid: string; name: string; why: string }[]
  escalated: boolean
  short: boolean
  capacity: { n: number; min: number; ok: boolean }
}

export type DelegationState = 'requested' | 'declined' | 'active' | 'upcoming' | 'expired'
export interface Delegation {
  uuid: string
  from: RequestUser
  to: RequestUser
  types: { uuid: string; name: string }[]
  starts: string
  ends: string
  reason: string | null
  state: DelegationState
  can_end: boolean
  /** the delegate answers an asked one; what opened it (a leave); whether it also lets them act as the delegator. */
  can_answer: boolean
  source: { type: string; label: string | null } | null
  acting_as: boolean
}

const data = <T>(r: unknown) => payload<T>(r)
/** An array answer: `{ data: [...] }` (payload() leaves arrays wrapped) or the bare array. */
const items = <T>(r: unknown): T[] => {
  const x = r as { data?: unknown } | null
  return (Array.isArray(r) ? r : Array.isArray(x?.data) ? x.data : []) as T[]
}

export const approvalsApi = {
  view: async (uuid: string, signal?: AbortSignal) => data<RequestView>(await api(`/requests/${uuid}/view`, { signal })),
  act: async (uuid: string, decision: 'approve' | 'reject', comment: string) => data<RequestView>(await api(`/requests/${uuid}/act`, { method: 'POST', body: { decision, comment } })),
  completeStep: async (uuid: string) => data<RequestView>(await api(`/requests/${uuid}/complete-step`, { method: 'POST' })),
  cancel: async (uuid: string) => data<RequestView>(await api(`/requests/${uuid}/cancel`, { method: 'POST' })),
  remind: async (uuid: string) => data<RequestView>(await api(`/requests/${uuid}/remind`, { method: 'POST' })),
  /** The records of a request about many, 50 to a page. */
  rows: async (uuid: string, page: number) => items<CoveredRows['first'][number]>(await api(`/requests/${uuid}/rows?page=${page}`)),
  notifications: async (uuid: string, signal?: AbortSignal) => data<NotificationsLog>(await api(`/requests/${uuid}/notifications`, { signal })),

  workflows: async (signal?: AbortSignal) => data<{ data: Workflow[] }>(await api('/request-types/list', { query: { params: { page: 1, per_page: 100 } }, signal })).data,
  actions: async () => items<WorkflowAction>(await api('/request-types/actions')),
  approverOptions: async () => items<ApproverGroup>(await api('/request-types/approver-options')),
  preview: async (steps: WorkflowStep[], locationUuid: string | null, signal?: AbortSignal) =>
    data<{ steps: StepPreview[] }>(await api('/request-types/preview', { method: 'POST', quiet: true, body: { steps: steps.map(stepBody), location_uuid: locationUuid }, signal })).steps,
  saveWorkflow: async (w: Workflow) =>
    data<Workflow>(await api(w.uuid ? `/request-types/${w.uuid}/edit` : '/request-types/create', { method: w.uuid ? 'PUT' : 'POST', body: { ...w, steps: w.steps.map(stepBody) } })),
  setActionActive: async (code: string, active: boolean) => data<Workflow>(await api(`/request-types/actions/${code}/active`, { method: 'POST', body: { active } })),

  createDelegation: async (body: { from_uuid?: string; to_uuid: string; type_uuids: string[]; starts: string; ends: string; reason: string } & ContextBody) =>
    data<Delegation>(await api('/approval-delegations/create', { method: 'POST', body })),
  endDelegation: async (uuid: string) => data<Delegation>(await api(`/approval-delegations/${uuid}/end`, { method: 'POST' })),
  /** the ones to and from me that are not over, the asked ones first. */
  mine: async () => data<{ data: Delegation[]; asked: number }>(await api('/approval-delegations/mine')),
  answerDelegation: async (uuid: string, accept: boolean) => data<Delegation>(await api(`/approval-delegations/${uuid}/${accept ? 'accept' : 'decline'}`, { method: 'POST' })),
}

const stepBody = (s: WorkflowStep) => ({ uuid: s.uuid, name: s.name, approvers: s.approvers.map(({ kind, id }) => ({ kind, id })), combinator: s.combinator, required: s.required, notify: s.notify })

/** The server's RequestView as the library's ApprovalSteps / ApproveDialog model. */
export function toApprovalRequest(r: RequestView): ApprovalRequest {
  const af = r.acting_for
  return {
    id: r.uuid,
    number: r.number,
    status: r.status,
    currentStep: r.current_step,
    typeName: r.type.name,
    subjectLabel: r.subject.label,
    actingFor: af ? (af.self ? { self: true } : { self: false, forName: af.for.name, until: af.until }) : null,
    steps: r.steps.map((s) => ({
      name: s.name,
      rule: s.rule,
      state: s.state,
      need: s.need,
      got: s.got,
      required: s.required,
      escalated: s.escalated,
      short: s.short,
      users: s.users.map((p) => ({ id: p.uuid, name: p.name, why: p.why })),
      decisions: s.decisions.map((d) => ({ by: d.by.name, actedBy: d.acted_by?.name ?? null, decision: d.decision, comment: d.comment, at: d.at })),
    })),
  }
}

/**
 * Where a request's subject opens, inside the organization: the record itself when the API gives its `subject.path`
 * (the module that asks for approval registers it with RequestPresenter::$subjectRoutes), else nowhere.
 */
export function subjectLink(subject: { kind?: string; path?: string | null }): string | null {
  return subject.path ? `/${subject.path.replace(/^\/+/, '')}` : null
}
