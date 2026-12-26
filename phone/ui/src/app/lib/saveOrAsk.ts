import { openModal } from '@/app/composables/useModal'
import { connected, DATA_MODE, dataHooks, type DataLayer } from '@/app/data'
import { i18n } from '@/app/i18n'
import { apiHooks } from '@/app/lib/api'
import { connection } from '@/app/lib/connection'
import { NotSavedYet, tellAsked, type Held } from '@/app/lib/held'
import { useAuthStore } from '@/app/stores/auth'
import { ApprovalGate } from '@/components/app/approvals'
import { REQUEST_STATUS, type ApprovalRequest } from '@/components/app/approvals/types'
import { toast } from '@/components/app/toast'
import { pickFormOnTop } from '@/app/forms'

/**
 * "This needs approval" for a create or an edit (app/lib/held.ts): what would change and who decides, over the form; Send
 * for approval sends the same save again with the note, which the server keeps as a request. Ends in NotSavedYet; or in
 * the server's answer when the approval was switched off meanwhile and it saved.
 */
export async function askToSave(held: Held, send: (note: string) => Promise<unknown>): Promise<unknown> {
  const t = i18n.global.t
  if (held.open) {
    toast(t('approvals.gate.alreadyTitle'), t('approvals.gate.alreadyBody', { no: held.open.number, status: t(REQUEST_STATUS[held.open.status as keyof typeof REQUEST_STATUS]?.label ?? held.open.status) }), 'Stamp')
    throw new NotSavedYet(false, t('approvals.gate.notSent'))
  }
  let asking: Promise<unknown> | undefined
  const requestIn = (answer: unknown) => (answer as { data?: { approval_request?: ApprovalRequest } } | null)?.data?.approval_request ?? null
  const { result } = openModal(ApprovalGate, {
    action: held.action,
    subject: { type: held.subject_type, id: held.subject_id ?? '', label: held.label },
    preview: held.preview,
    changes: held.changes,
    creates: held.creates,
    rows: held.rows,
    // a new record made from a picker's create row: the field that asked stays as it was until it is approved
    sentLine: held.creates && held.action === `${pickFormOnTop()}.create` ? t('pickers.createWaits', { name: held.label }) : undefined,
    send: async ({ note }: { note: string }) => {
      asking = send(note)
      return requestIn(await asking)
    },
  })
  await result
  // closed while its answer was on the way: what the server did counts, not that the question is gone
  const answer = await asking?.catch(() => undefined)
  const sent = !!requestIn(answer)
  if (answer !== undefined && !sent) return answer // switched off meanwhile: the server saved it, so the form goes on as after any save
  if (sent) tellAsked()
  throw new NotSavedYet(sent, t(sent ? 'approvals.gate.sentTitle' : 'approvals.gate.notSent'))
}

/**
 * Every save passes here. Asking needs signal and is never queued, so an app that keeps its records on the phone sends a
 * save the profile says will wait straight to the server; one switched on since is refused when it syncs, as any change
 * the server refuses.
 */
export async function saveOrAsk<T>(args: Parameters<DataLayer['save']>, now: () => Promise<T>): Promise<T> {
  const editing = !!args[2]
  if (DATA_MODE !== 'sync' || !useAuthStore().waits(`${args[0]}.${editing ? 'edit' : 'create'}`)) return now()
  if (connection.lost) {
    const t = i18n.global.t
    toast(t(editing ? 'phone.record.requestSave' : 'phone.record.requestCreate'), t('phone.record.needsSignal'), 'WifiOff')
    throw new NotSavedYet(false, t('phone.record.needsSignal'))
  }
  return connected.save<T>(...args)
}

export function startSaveOrAsk(): void {
  apiHooks.onHeld = askToSave
  dataHooks.save = saveOrAsk
}
