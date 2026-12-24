import { api, ApiError } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { openModal } from '@/app/composables/useModal'
import { modules, type ActionDefinition } from '@/app/modules'
import { useWorkflow, type WorkflowLookup } from '@/app/lib/workflowStatuses'
import { useAuthStore } from '@/app/stores/auth'
import { useApprovalGate } from '@/components/app/approvals/useApprovalGate'
import { toast } from '@/components/app/toast'
import type { MenuItem } from '@/components/ui/dropdown-menu'
import { computed, defineAsyncComponent, markRaw, type Component, type ComputedRef } from 'vue'
import { useI18n } from 'vue-i18n'
import ActionConfirmDialog from '@/components/app/record-actions/ActionConfirmDialog.vue'
import { approvalGateClient } from '@/components/app/record-actions/approvalGateClient'

const kebab = (s: string) => s.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase()
const asComponent = (c: NonNullable<ActionDefinition['component']>): Component =>
  markRaw(typeof c === 'function' && !('setup' in c) && !('render' in c) ? defineAsyncComponent(c as () => Promise<Component>) : (c as Component))

/** "from": does the action apply to the record in its status (always, without a "from")? */
export function actionApplies(a: ActionDefinition, row: Record<string, unknown> | null, statuses: WorkflowLookup | undefined): boolean {
  if (!a.from || !row) return !a.from
  // a record without a status yet is in the first one, as the server makes it
  const id = row[a.from.column] as number | null | undefined
  const code = id == null ? statuses?.rows.value[0]?.code : statuses?.byId(id)?.code
  return code != null && a.from.codes.includes(code)
}

export interface RecordActionsOptions<R> {
  /** The module's key (Tasks) and its API path (tasks). */
  module: string
  path: string
  /** The record on the page, its uuid and the name it is shown by. */
  record: () => (R & { uuid: string }) | null
  name: (row: R) => string
  /** After an action ran, with the record as the action returned it (bare: reload the page's view for relations). */
  done: (row: R) => void
}

export interface RecordActions {
  /** The header buttons this user may use. */
  header: ComputedRef<ActionDefinition[]>
  /** The More menu items this user may use (ids `action:{key}`). */
  more: ComputedRef<MenuItem[]>
  run: (key: string) => void
  /** A More item: runs it when it is an action's; false otherwise. */
  onMore: (item: MenuItem) => boolean
}

/**
 * a details page's declared actions (ModuleDefinition.actions): placed, gated by permission (none while viewing
 * as someone else), confirmed or opened in their dialog, sent for approval when a workflow applies, then
 * run with POST /{path}/{uuid}/{action}.
 */
export function useRecordActions<R>(o: RecordActionsOptions<R>): RecordActions {
  const { t } = useI18n()
  const auth = useAuthStore()
  const declared = modules.find((m) => m.key === o.module)?.actions ?? []
  // the workflows the actions' "from" read the record's status in
  const lookups = new Map<string, WorkflowLookup>()
  for (const a of declared) if (a.from && !lookups.has(a.from.workflow)) lookups.set(a.from.workflow, useWorkflow(a.from.workflow))
  const allowed = computed(() =>
    auth.viewAs
      ? []
      : declared.filter((a) => auth.can(a.permission ?? `${o.module}.${a.key}`) && actionApplies(a, o.record() as Record<string, unknown> | null, a.from ? lookups.get(a.from.workflow) : undefined)),
  )
  /** The organization's Owner put this action behind an approval. */
  const waits = (a: ActionDefinition) => auth.waits(`${o.module}.${a.key}`)
  const word = (a: ActionDefinition) => (waits(a) ? t('recordActions.request', { action: t(a.label), lower: t(a.label).replace(/^./, (c) => c.toLowerCase()) }) : t(a.label))
  // The gate is made once (it needs the setup context); the fields of the action being sent ride on its request.
  let fields: Record<string, unknown> = {}
  const { gate } = useApprovalGate(approvalGateClient(() => fields))

  async function send(a: ActionDefinition, row: R & { uuid: string }, data: Record<string, unknown>): Promise<void> {
    const go = async () => {
      const fresh = payload<R>(await api(`/${o.path}/${row.uuid}/${kebab(a.key)}`, { method: 'POST', body: data }))
      toast(a.done ? t(a.done) : t('recordActions.done', { action: t(a.label) }), o.name(row), a.icon ?? 'CircleCheck') // what happened, not the button's word
      o.done(fresh)
    }
    fields = data
    if (!a.approval && !waits(a)) {
      try {
        return await go()
      } catch (e) {
        if (!(e instanceof ApiError && e.status === 409 && (e.data as { approval?: boolean } | null)?.approval)) throw e
        // switched on since this page loaded: ask for it instead
      }
    }
    await gate(`${o.module}.${a.key}`, { type: o.module, id: row.uuid, label: o.name(row) }, go)
  }

  function run(key: string) {
    const a = allowed.value.find((x) => x.key === key)
    const row = o.record()
    if (!a || !row) return
    if (a.component) {
      openModal(asComponent(a.component), { row, submit: (data: Record<string, unknown>) => send(a, row, data) })
    } else if (a.confirm || a.danger) {
      openModal(ActionConfirmDialog, { label: t(a.label), icon: a.icon, name: o.name(row), danger: a.danger, effect: a.effect ? t(a.effect) : undefined, run: () => send(a, row, {}) })
    } else {
      void send(a, row, {}).catch((e: unknown) => toast(t(a.label), e instanceof Error ? e.message : t('recordActions.failed'), 'TriangleAlert'))
    }
  }

  return {
    // the page writes t(label): "Request to close" is no key, so it is written as it is
    header: computed(() => allowed.value.filter((a) => a.button === 'header').map((a) => (waits(a) ? { ...a, label: word(a), icon: 'Stamp', danger: false } : a))),
    more: computed(() => allowed.value.filter((a) => a.button === 'more').map((a) => ({ id: `action:${a.key}`, label: word(a), icon: waits(a) ? 'Stamp' : a.icon, destructive: a.danger && !waits(a) }))),
    run,
    onMore: (item) => {
      if (!item.id?.startsWith('action:')) return false
      run(item.id.slice('action:'.length))
      return true
    },
  }
}
