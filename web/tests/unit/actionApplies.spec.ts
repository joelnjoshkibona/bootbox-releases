import { describe, expect, it } from 'vitest'
import type { ActionDefinition } from '../../src/app/modules'
import type { WorkflowLookup } from '../../src/app/lib/workflowStatuses'
import { actionApplies } from '../../src/components/app/record-actions/useRecordActions'

const statuses = { byId: (id: unknown) => ({ 1: { code: 'draft' }, 2: { code: 'submitted' }, 3: { code: 'approved' } } as Record<number, { code: string }>)[Number(id)] } as unknown as WorkflowLookup
const submit: ActionDefinition = { key: 'submit', label: 'x', button: 'header', from: { workflow: 'task', column: 'task_status_id', codes: ['draft'] } }

/** "from": an action is offered only on a record in a status it applies from. */
describe('actionApplies', () => {
  it('offers an action without "from" in every status', () => {
    expect(actionApplies({ key: 'note', label: 'x', button: 'more' }, { task_status_id: 3 }, statuses)).toBe(true)
  })
  it('offers it in a status it applies from, not in another', () => {
    expect(actionApplies(submit, { task_status_id: 1 }, statuses)).toBe(true)
    expect(actionApplies(submit, { task_status_id: 3 }, statuses)).toBe(false) // an approved task is not submitted again
  })
  it('does not offer it before the record or its statuses are there', () => {
    expect(actionApplies(submit, null, statuses)).toBe(false)
    expect(actionApplies(submit, { task_status_id: 1 }, undefined)).toBe(false)
  })
})
