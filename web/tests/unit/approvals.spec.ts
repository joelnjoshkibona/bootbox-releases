import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { ModalHost } from '@/components/app/modal-host'
import { ApprovalGate, ApprovalSteps, toggleChannel, type ApprovalRequest, type ApprovalSubject } from '@/components/app/approvals'
import { openModal } from '@/app/composables/useModal'
import { i18n } from '@/app/i18n'

const req: ApprovalRequest = {
  id: 1,
  number: 'RQ-2026-0014',
  status: 'in_review',
  currentStep: 1,
  actingFor: { self: true },
  steps: [
    { name: 'Location head', rule: 'Any 1', state: 'done', need: 1, got: 1, users: [], decisions: [{ by: 'Hamisi Swai', decision: 'approved', at: Date.now() }] },
    { name: 'Admin sign-off', rule: 'Any 1', state: 'current', need: 1, got: 0, users: [{ id: 1, name: 'Amina Juma', why: 'Owner (main role)' }], decisions: [] },
  ],
}

afterEach(() => {
  document.body.innerHTML = ''
})

describe('approvals', () => {
  it('in-app is always included and order stays canonical', () => {
    expect(toggleChannel(['in_app', 'email'], 'in_app')).toEqual(['in_app', 'email'])
    expect(toggleChannel(['email'], 'push')).toEqual(['in_app', 'email', 'push'])
    expect(toggleChannel(['in_app', 'email', 'sms'], 'email')).toEqual(['in_app', 'sms'])
  })

  it('a rejection needs a reason', async () => {
    const host = mount(ModalHost, { attachTo: document.body, global: { plugins: [i18n] } })
    const w = mount(ApprovalSteps, { props: { request: req }, attachTo: document.body, global: { plugins: [i18n] } })
    ;(w.vm as unknown as { decide: (m: 'approve' | 'reject') => void }).decide('reject')
    await flushPromises()
    const reject = () => [...document.body.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Reject') as HTMLButtonElement
    expect(reject().disabled).toBe(true)
    const ta = document.body.querySelector('#ap-c') as HTMLTextAreaElement
    ta.value = 'Use the dashboard instead.'
    ta.dispatchEvent(new Event('input'))
    await flushPromises()
    expect(reject().disabled).toBe(false)
    reject().click()
    expect(w.emitted('reject')?.[0]).toEqual(['Use the dashboard instead.'])
    w.unmount()
    host.unmount()
  })

  it('the gate prefills the note the subject brings and sends it', async () => {
    const host = mount(ModalHost, { attachTo: document.body, global: { plugins: [i18n] } })
    const sent: { note: string }[] = []
    const send = async (input: { action: string; subject: ApprovalSubject; note: string }) => {
      sent.push({ note: input.note })
      return req
    }
    openModal(ApprovalGate, { action: 'Tasks.close', subject: { type: 'task', id: 'u1', label: 'TK-0001', note: 'Agreed with the customer' }, preview: { typeName: 'Close a task', steps: [{ name: 'Lead', rule: 'Any 1', users: ['Amina Juma'] }] }, send })
    await flushPromises()
    const ta = document.body.querySelector('textarea') as HTMLTextAreaElement
    expect(ta.value).toBe('Agreed with the customer')
    const btn = [...document.body.querySelectorAll('button')].find((b) => b.textContent?.includes('Send for approval')) as HTMLButtonElement
    btn.click()
    await flushPromises()
    expect(sent).toEqual([{ note: 'Agreed with the customer' }])
    host.unmount()
  })
})
