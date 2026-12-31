import { inLanguage } from '@/app/lib/workflowStatuses'
import { toast } from '@/components/app/toast'
import { ApiError } from '@/app/lib/api'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { connected, data, DATA_MODE } from '@/app/data'
import { openModal } from '@/app/composables/useModal'
import { ask } from '@/app/lib/confirm'
import { connection } from '@/app/lib/connection'
import { useMe } from '@/app/lib/session'
import { modules as allModules, type RecordAction } from '@/app/modules'
import { useApprovalGate } from '@/components/app/approvals/useApprovalGate'
import ActionSheet from '@/components/app/record/ActionSheet.vue'
import { approvalGateClient } from '@/components/app/record/approvalGateClient'
import { NotSavedYet } from '@/app/lib/held'

/** What the composable needs of the module's workflow (useWorkflow): a status by its code. */
interface Statuses {
  byCode: (code: string | null | undefined) => { id: number } | undefined
  byId?: (id: number | null | undefined) => { code: string } | undefined
  rows?: { value: readonly { code: string }[] }
}

/** An action's "from": does the action apply to the record in its status (always, without a "from")? */
export function actionApplies(a: RecordAction, record: Record<string, unknown> | null, statuses: Statuses | undefined, statusColumn: string | undefined): boolean {
  if (!a.from) return true
  if (!record || !statusColumn) return false
  // a record without a status yet (made on the phone in phone mode) is in the first one, as the server would make it
  const id = record[statusColumn] as number | null | undefined
  const code = id == null ? statuses?.rows?.value[0]?.code : statuses?.byId?.(id)?.code
  return code != null && a.from.includes(code)
}

/**
 * Why an action cannot run now, or null: on the phone with no server, an action that declares nothing it does there;
 * in sync mode without signal, one that may wait for approval (it is never queued).
 */
export function blockedReason(a: RecordAction, mode: string, signalLost: boolean, waits = false): 'needsServer' | 'needsSignal' | null {
  if (mode === 'phone' && (a.reverses || (!a.status && !a.fields?.length))) return 'needsServer'
  if (mode === 'sync' && (a.approval || waits || a.reverses) && signalLost) return 'needsSignal'
  return null
}

/**
 * What an action does to the phone's copy at once: its fields, the status it moves to, and each picked record's old
 * link cleared (its new name comes with the next sync or read).
 */
export function localChanges(a: RecordAction, input: Record<string, unknown>, statusId: number | undefined, statusColumn: string | undefined): Record<string, unknown> {
  const changes: Record<string, unknown> = { ...input }
  for (const f of a.fields ?? []) if (f.kind === 'record' && f.key.endsWith('_id')) changes[f.key.slice(0, -3)] = null
  if (statusId !== undefined && statusColumn) changes[statusColumn] = statusId
  return changes
}

export interface RecordActionsOptions<T extends { uuid: string }> {
  /** The module's key (Tasks). */
  module: string
  record: () => T | null
  /** The record's name, for the questions and the approval request. */
  label: () => string
  /** The module's statuses and the record's status column, so a status action shows at once on the phone. */
  statuses?: Statuses
  statusColumn?: string
  /** Called once it is done, with the record as the action left it (the page reads it again for its links). */
  onDone: (record: T) => void
  /** For tests: the module definitions (default: every module). */
  definitions?: typeof allModules
}

export interface ShownAction {
  key: string
  label: string
  icon: string
  danger: boolean
  /** Why it cannot run now (it needs the server, or signal), or null. */
  blocked: string | null
  /** A button on the page (else in the More sheet). */
  header: boolean
}

/**
 * a record's declared actions on the phone. The module's `actions` (module.ts) for whoever holds `{Module}.{action}`:
 * the header ones as buttons, the rest for the More sheet. Running one asks when it says so (confirm, danger), opens its
 * action sheet when it has fields, then:
 *   connected        sent at once; one that waits for approval goes through the approval gate
 *   sync             queued like an edit, its declared status and fields shown at once (an approval action needs signal)
 *   phone            its declared status and fields applied here; any other action needs a server
 */
export function useRecordActions<T extends { uuid: string }>(o: RecordActionsOptions<T>) {
  const { t, locale } = useI18n()
  const { can, auth } = useMe()
  const declared = computed<Record<string, RecordAction>>(() => (o.definitions ?? allModules).find((m) => m.key === o.module)?.actions ?? {})
  const word = (a: { label: string; label_sw?: string; labels?: Record<string, string> }) => inLanguage(a.label, a.labels, locale.value, a.label_sw)
  // made here, in setup (it reads the i18n of the component): the input of the action being run is handed to it per run
  let gateInput: Record<string, unknown> = {}
  let gateLabel = ''
  const gate = useApprovalGate({ ...approvalGateClient(() => gateInput), onRequested: () => toast(t('phone.record.sentForApproval'), gateLabel, 'Stamp') })

  /** The organization's Owner put this action behind an approval. */
  const waits = (key: string) => auth.waits(`${o.module}.${key}`)
  const asked = (key: string, a: RecordAction) => (waits(key) ? t('phone.record.requestTo', { action: word(a), lower: word(a).replace(/^./, (c) => c.toLowerCase()) }) : word(a))
  function blocked(key: string, a: RecordAction): string | null {
    const why = blockedReason(a, DATA_MODE, connection.lost, waits(key))
    return why ? t(`phone.record.${why}`) : null
  }
  const shown = computed<ShownAction[]>(() =>
    auth.viewAs
      ? []
      : Object.entries(declared.value)
          .filter(([key, a]) => can(`${o.module}.${key}`) && actionApplies(a, o.record() as Record<string, unknown> | null, o.statuses, o.statusColumn))
          .map(([key, a]) => ({ key, label: asked(key, a), icon: waits(key) ? 'Stamp' : (a.icon ?? 'Zap'), danger: !!a.danger && !waits(key), blocked: blocked(key, a), header: a.button === 'header' })),
  )
  const header = computed(() => shown.value.filter((a) => a.header))
  const more = computed(() => shown.value.filter((a) => !a.header))

  async function run(key: string): Promise<void> {
    const a = declared.value[key]
    const record = o.record()
    if (!a || !record) return
    const reason = blocked(key, a)
    if (reason) {
      toast(word(a), reason, 'WifiOff')
      return
    }
    if ((a.confirm || a.danger) && !waits(key)) {
      const yes = await ask({ title: t('phone.record.confirmTitle', { action: word(a), name: o.label() }), text: a.danger ? t('phone.record.cantUndo') : t('phone.record.confirmText'), action: word(a), tone: a.danger ? 'destructive' : 'primary', cancel: t('phone.common.cancel') })
      if (!yes) return
    }
    let input: Record<string, unknown> = {}
    if (a.fields?.length) {
      const answer = await new Promise<Record<string, unknown> | undefined>((answered) => {
        const handle = openModal(ActionSheet, { title: word(a), fields: a.fields, record, onAnswer: answered })
        void handle.result.then(() => answered(undefined)) // dismissed (a later call does nothing)
      })
      if (!answer) return
      input = answer
    }
    const changes = localChanges(a, input, a.status ? o.statuses?.byCode(a.status)?.id : undefined, o.statusColumn)

    const send = (layer = data) => layer.action<T>(o.module, key, record.uuid, input, changes)
    try {
      let done: T | undefined
      const may = !!a.approval || waits(key)
      const askFirst = () => {
        // never queued: asked of the server now, through the approval gate when a workflow applies
        gateInput = input
        gateLabel = word(a)
        return gate.gate(`${o.module}.${key}`, { type: o.module, id: record.uuid, label: o.label() }, async () => (done = await send(connected)))
      }
      if (may && DATA_MODE !== 'phone') await askFirst()
      else {
        try {
          done = await send()
        } catch (e) {
          // switched on since the profile was read: ask for it instead
          if (!(e instanceof ApiError && e.status === 409 && (e.data as { approval?: boolean } | null)?.approval)) throw e
          await askFirst()
        }
      }
      if (done) {
        toast(word(a), DATA_MODE === 'sync' && !may ? t('phone.record.waitsToSend') : o.label(), a.icon ?? 'Check')
        o.onDone(done)
      }
    } catch (e) {
      if (!(e instanceof NotSavedYet)) toast(word(a), e instanceof ApiError ? e.message : e instanceof Error ? e.message : t('phone.common.loadFailed'), 'CircleAlert')
    }
  }

  return { header, more, run, declared }
}
