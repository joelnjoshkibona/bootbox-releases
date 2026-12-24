import { describe, expect, it } from 'vitest'
import { actionApplies, blockedReason, localChanges } from '@/components/app/record/useRecordActions'

/* what a record action can do in each data mode, and what it does to the phone's copy at once. */
describe('record actions on the phone', () => {
  const close = { label: 'Close', status: 'done', approval: true }
  const reassign = { label: 'Reassign', fields: [{ key: 'assignee_id', kind: 'record' as const, label: 'Assignee', module: 'Users' }] }
  const recount = { label: 'Recount' }

  it('needs a server on the phone unless it declares what it does, and signal in sync mode when it may wait for approval', () => {
    expect(blockedReason(recount, 'phone', false)).toBe('needsServer')
    expect(blockedReason(close, 'phone', true)).toBeNull()
    expect(blockedReason(reassign, 'phone', false)).toBeNull()
    expect(blockedReason(close, 'sync', true)).toBe('needsSignal')
    expect(blockedReason(close, 'sync', false)).toBeNull()
    expect(blockedReason(reassign, 'sync', true)).toBeNull() // queued like an edit
    expect(blockedReason(recount, 'connected', true)).toBeNull()
  })

  it('shows its status and fields at once, and clears a picked record\'s old link', () => {
    expect(localChanges(close, {}, 4, 'task_status_id')).toEqual({ task_status_id: 4 })
    expect(localChanges(reassign, { assignee_id: 7 }, undefined, 'task_status_id')).toEqual({ assignee_id: 7, assignee: null })
    expect(localChanges(recount, {}, undefined, undefined)).toEqual({})
  })

  it('offers an action only in a status it applies from (its "from")', () => {
    const statuses = { byCode: () => undefined, byId: (id: number | null | undefined) => (id === 1 ? { code: 'draft' } : id === 3 ? { code: 'approved' } : undefined) }
    const submit = { label: 'Submit', from: ['draft'] }
    expect(actionApplies(submit, { quote_status_id: 1 }, statuses, 'quote_status_id')).toBe(true)
    expect(actionApplies(submit, { quote_status_id: 3 }, statuses, 'quote_status_id')).toBe(false)
    expect(actionApplies({ label: 'Note' }, { quote_status_id: 3 }, statuses, 'quote_status_id')).toBe(true)
    expect(actionApplies(submit, null, statuses, 'quote_status_id')).toBe(false)
    // made on the phone in phone mode: no status yet, so the first one (found by the release check's phone lane)
    expect(actionApplies(submit, { quote_status_id: null }, { ...statuses, rows: { value: [{ code: 'draft' }, { code: 'approved' }] } }, 'quote_status_id')).toBe(true)
  })
})

describe('a reverse action', () => {
  it('needs the server: not on the phone alone, not in sync without signal', () => {
    const reopen = { label: 'Reopen', button: 'more' as const, reverses: 'close', from: ['done'] }
    expect(blockedReason(reopen, 'phone', false)).toBe('needsServer')
    expect(blockedReason(reopen, 'sync', true)).toBe('needsSignal')
    expect(blockedReason(reopen, 'sync', false)).toBeNull()
  })
})

