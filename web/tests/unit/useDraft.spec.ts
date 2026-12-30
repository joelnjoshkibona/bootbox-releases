import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick, reactive } from 'vue'
import { DRAFT_AUTOSAVE_MS, useFormDraft, type DraftRecord, type DraftsClient, type DraftSummary } from '@/app/composables/useDraft'

function memoryClient(seed: { find?: DraftRecord | null; list?: DraftSummary[] } = {}) {
  const client = {
    save: vi.fn<DraftsClient['save']>(async () => ({ uuid: 'd-1' })),
    find: vi.fn<DraftsClient['find']>(async () => seed.find ?? null),
    forContext: vi.fn<DraftsClient['forContext']>(async () => seed.list ?? []),
    mine: vi.fn<DraftsClient['mine']>(async () => []),
    discard: vi.fn<DraftsClient['discard']>(async () => undefined),
  }
  return client
}

describe('useFormDraft', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => vi.useRealTimers())

  it('autosaves 4 seconds after the last change, without excluded keys', async () => {
    const form = reactive({ name: '', password: '' })
    const client = memoryClient()
    const draft = useFormDraft({ module: 'Locations', getPayload: () => ({ ...form }), applyPayload: (p) => Object.assign(form, p), exclude: ['password'], client })
    await draft.arm()
    expect(client.forContext).toHaveBeenCalledWith({ module: 'Locations', module_group: 'Core' })

    form.name = 'Dodoma'
    form.password = 'secret'
    await nextTick()
    expect(draft.state.value).toBe('dirty')
    await vi.advanceTimersByTimeAsync(DRAFT_AUTOSAVE_MS - 1)
    form.name = 'Dodoma Branch' // typing again restarts the wait
    await nextTick()
    await vi.advanceTimersByTimeAsync(DRAFT_AUTOSAVE_MS - 1)
    expect(client.save).not.toHaveBeenCalled()
    await vi.advanceTimersByTimeAsync(1)
    expect(client.save).toHaveBeenCalledTimes(1)
    const body = client.save.mock.calls[0][0]
    expect(body).toMatchObject({ module: 'Locations', form_type: 'create', payload: { name: 'Dodoma Branch' } })
    expect(body.payload).not.toHaveProperty('password')
    expect(body.record_key).toBeTruthy()
    expect(draft.state.value).toBe('saved')
  })

  it('drops the draft when the form is changed back to how it started', async () => {
    const form = reactive({ name: 'A' })
    const client = memoryClient()
    const draft = useFormDraft({ module: 'Locations', getPayload: () => ({ ...form }), applyPayload: (p) => Object.assign(form, p), client })
    await draft.arm()
    form.name = 'B'
    await nextTick()
    await vi.advanceTimersByTimeAsync(DRAFT_AUTOSAVE_MS)
    expect(client.save).toHaveBeenCalledTimes(1)
    form.name = 'A'
    await nextTick()
    await vi.advanceTimersByTimeAsync(DRAFT_AUTOSAVE_MS)
    expect(client.save).toHaveBeenCalledTimes(1)
    expect(client.discard).toHaveBeenCalledWith('d-1')
    expect(draft.state.value).toBe('idle')
  })

  it('edit: autosave waits for the restore banner, then restores the payload', async () => {
    const form = reactive({ phone: '1' })
    const client = memoryClient({ find: { uuid: 'd-9', payload: { phone: '+255 700 022 414' }, updated_at: '2026-10-11T08:00:00Z' } })
    const draft = useFormDraft({ module: 'Locations', uuid: 'aru', getPayload: () => ({ ...form }), applyPayload: (p) => Object.assign(form, p), client })
    await draft.arm()
    expect(client.find).toHaveBeenCalledWith({ module: 'Locations', module_group: 'Core', form_type: 'edit', record_key: 'aru' })
    expect(draft.pendingRestore.value?.uuid).toBe('d-9')

    form.phone = '2'
    await nextTick()
    await vi.advanceTimersByTimeAsync(DRAFT_AUTOSAVE_MS)
    expect(client.save).not.toHaveBeenCalled()

    draft.restore()
    expect(form.phone).toBe('+255 700 022 414')
    expect(draft.state.value).toBe('saved')
    await nextTick()
    await vi.advanceTimersByTimeAsync(DRAFT_AUTOSAVE_MS)
    expect(client.save).not.toHaveBeenCalled() // restoring is not a change

    form.phone = '3'
    await nextTick()
    await vi.advanceTimersByTimeAsync(DRAFT_AUTOSAVE_MS)
    expect(client.save.mock.calls[0][0]).toMatchObject({ form_type: 'edit', record_key: 'aru', payload: { phone: '3' } })
  })

  it('flush() saves pending changes at once; discardOnSuccess() deletes the draft', async () => {
    const form = reactive({ name: '' })
    const client = memoryClient()
    const draft = useFormDraft({ module: 'Locations', getPayload: () => ({ ...form }), applyPayload: (p) => Object.assign(form, p), client })
    await draft.arm()
    form.name = 'X'
    await nextTick()
    await draft.flush()
    expect(client.save).toHaveBeenCalledTimes(1)
    await draft.discardOnSuccess()
    expect(client.discard).toHaveBeenCalledWith('d-1')
    form.name = 'Y'
    await nextTick()
    await vi.advanceTimersByTimeAsync(DRAFT_AUTOSAVE_MS)
    expect(client.save).toHaveBeenCalledTimes(1)
  })

  it.each(['kept', 'refused'])('a draft still on its way when the record is saved does not stay behind (%s)', async (answer) => {
    const form = reactive({ name: '' })
    const client = memoryClient()
    let answered = () => {}
    client.save.mockImplementationOnce(() => new Promise((ok, no) => (answered = () => (answer === 'kept' ? ok({ uuid: 'd-late' }) : no(new Error('offline'))))))
    const draft = useFormDraft({ module: 'Locations', getPayload: () => ({ ...form }), applyPayload: (p) => Object.assign(form, p), client })
    await draft.arm()
    form.name = 'Dodoma'
    await nextTick()
    await vi.advanceTimersByTimeAsync(DRAFT_AUTOSAVE_MS)
    await draft.discardOnSuccess() // the record was saved first
    answered()
    await vi.advanceTimersByTimeAsync(0)
    expect(draft.state.value).toBe('idle') // closing says nothing of a draft
    if (answer === 'kept') expect(client.discard).toHaveBeenCalledWith('d-late')
  })

  it('shows "Couldn\'t save draft" state when the server refuses', async () => {
    const form = reactive({ name: '' })
    const client = memoryClient()
    client.save.mockRejectedValueOnce(new Error('offline'))
    const draft = useFormDraft({ module: 'Locations', getPayload: () => ({ ...form }), applyPayload: (p) => Object.assign(form, p), client })
    await draft.arm()
    form.name = 'X'
    await nextTick()
    await vi.advanceTimersByTimeAsync(DRAFT_AUTOSAVE_MS)
    expect(draft.state.value).toBe('error')
  })
})
