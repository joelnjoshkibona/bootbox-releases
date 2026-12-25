import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { i18n } from '@/app/i18n'
import { api } from '@/app/lib/api'

/* A record's History: after an editor changes a task's location and due date, it says what changed by the names the
   form gives those fields, in the reader's language (the API sends them so), never by their columns. */
vi.mock('@/app/lib/api', async (orig) => ({ ...(await orig<typeof import('@/app/lib/api')>()), api: vi.fn() }))
const page = (labels: string[]) => ({
  data: [{ id: 2, action: 'update', user: { id: 5, name: 'Rehema Mushi' }, created_at: '2026-12-24T09:00:00Z', changed_fields_summary: ['location_id', 'due_date'], changed_fields_labels: labels }],
  pagination: { has_more: false },
})

const { ActivityHistoryCard } = await import('@/components/app/module-page')
const open = async () => {
  const card = mount(ActivityHistoryCard, { props: { endpoint: '/tasks/t-1/activity' }, global: { plugins: [i18n] } })
  await flushPromises()
  return card.text()
}

describe('History', () => {
  it('names the changed fields as the form does, in English and in Swahili', async () => {
    i18n.global.locale.value = 'en'
    vi.mocked(api).mockResolvedValueOnce(page(['Location', 'Due date']))
    expect(await open()).toContain('Rehema Mushi changed Location, Due date')

    i18n.global.locale.value = 'sw'
    vi.mocked(api).mockResolvedValueOnce(page(['Eneo', 'Tarehe ya mwisho']))
    const text = await open()
    expect(text).toContain('Rehema Mushi amebadilisha Eneo, Tarehe ya mwisho')
    expect(text).not.toMatch(/location|due/i)
    i18n.global.locale.value = 'en'
  })
})
