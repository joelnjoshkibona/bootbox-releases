import { describe, expect, it, vi, beforeEach } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

/* dates, related records and choices are picked from sheets; workflow statuses on the phone. */
vi.mock('vue-i18n', async (orig) => ({ ...(await orig<object>()), useI18n: () => ({ t: (k: string) => k, locale: { value: 'en' } }) }))
vi.mock('@/app/i18n', async (orig) => ({ ...(await orig<object>()), intl: () => 'en-GB' }))
vi.mock('@/components/ui/Sheet.vue', () => ({ default: { props: ['open'], template: '<div v-if="open"><slot /><slot name="footer" /></div>' } }))
const lists = vi.hoisted(() => ({ calls: [] as { module: string; query: unknown }[] }))
vi.mock('@/app/data', () => ({
  DATA_MODE: 'connected',
  // a link is the record's id, or its uuid when it has none yet
  linkOf: (r: { id?: unknown; uuid?: unknown }) => (r.id !== undefined && r.id !== null && r.id !== '' ? Number(r.id) : String(r.uuid)),
  data: {
    list: async (module: string, query: { params?: { page?: number } }) => {
      lists.calls.push({ module, query })
      const page = query.params?.page ?? 1
      return { data: page === 1 ? [{ id: 1, name: 'Amina Juma' }, { id: 2, name: 'Baraka Mushi' }] : [{ id: 3, name: 'Rehema Mrema' }], meta: { current_page: page, last_page: 2, per_page: 2, total: 3 } }
    },
  },
}))
const api = vi.hoisted(() => ({ fn: vi.fn() }))
vi.mock('@/app/lib/api', () => ({ apiContext: { organization: 'kilima' } }))
vi.mock('@/app/backend', () => ({ backend: () => ({ workflowStatuses: (w: string) => api.fn(w) }) }))

import DateField from '@/components/ui/DateField.vue'
import RecordPick from '@/components/ui/RecordPick.vue'
import { _resetWorkflows, useWorkflow } from '@/app/lib/workflowStatuses'

beforeEach(() => {
  lists.calls = []
  api.fn.mockReset()
  _resetWorkflows()
  localStorage.clear()
})

describe('DateField', () => {
  it('shows the date in the locale, opens a month grid and picks a day as YYYY-MM-DD', async () => {
    const w = mount(DateField, { props: { modelValue: '2030-01-15', label: 'Due date' } })
    expect(w.find('button').text()).toContain('15 Jan 2030')
    await w.find('button').trigger('click')
    expect(w.find('[data-testid="date-sheet-month"]').text()).toBe('January 2030')
    expect(w.find('[data-date="2030-01-15"]').attributes('aria-pressed')).toBe('true')
    await w.find('[data-date="2030-01-20"]').trigger('click')
    expect(w.emitted('update:modelValue')?.[0]).toEqual(['2030-01-20'])
  })
})

describe('RecordPick', () => {
  it('searches the related module through the data client, shows more, and picks a record', async () => {
    vi.useFakeTimers()
    const w = mount(RecordPick, { props: { modelValue: null, module: 'Users', label: 'Assignee' } })
    await w.find('button').trigger('click')
    await flushPromises()
    expect(lists.calls[0]).toEqual({ module: 'Users', query: { filters: {}, params: { page: 1, per_page: 20, sort: 'name', order: 'asc' } } })
    expect(w.findAll('[role="option"]').map((o) => o.text())).toEqual(['Amina Juma', 'Baraka Mushi'])
    await w.findAll('button').find((b) => b.text() === 'pickers.showMore')!.trigger('click')
    await flushPromises()
    expect(w.findAll('[role="option"]')).toHaveLength(3)
    await w.find('input').setValue('reh')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    expect(lists.calls.at(-1)?.query).toMatchObject({ filters: { search: { operator: 'contains', value: 'reh' } }, params: { page: 1 } })
    await w.findAll('[role="option"]')[1].trigger('click')
    expect(w.emitted('update:modelValue')?.[0]).toEqual([2])
    expect(w.find('button').text()).toContain('Baraka Mushi')
    vi.useRealTimers()
  })
})

describe('useWorkflow on the phone', () => {
  const declared = [
    { code: 'open', label: 'Open', tone: 'info' as const, sort_order: 1 },
    { code: 'done', label: 'Done', tone: 'ok' as const, sort_order: 2, is_terminal: true },
  ]

  it('starts from the declared defaults, then keeps the organization\'s statuses for offline use', async () => {
    api.fn.mockResolvedValue([{ id: 41, code: 'open', label: 'Wazi kabisa', label_sw: null, tone: 'info', sort_order: 1, is_terminal: false }])
    const wf = useWorkflow('task', declared)
    expect(wf.rows.value.map((s) => [s.id, s.code])).toEqual([[1, 'open'], [2, 'done']])
    await flushPromises()
    expect(api.fn).toHaveBeenCalledWith('task')
    expect(wf.byCode('open')?.label).toBe('Wazi kabisa')
    expect(JSON.parse(localStorage.getItem('bootbox.wf.kilima:task') ?? '[]')[0].id).toBe(41)

    // offline next time: what was kept, not the defaults
    _resetWorkflows()
    api.fn.mockRejectedValue(new Error('offline'))
    const again = useWorkflow('task', declared)
    expect(again.byId(41)?.label).toBe('Wazi kabisa')
  })

  it('reads a record with no status yet as in the first status (as the server makes it)', () => {
    // found rebuilding the V1 demo: a record made in phone mode showed no status and hid its actions
    api.fn.mockRejectedValue(new Error('offline')) // the declared statuses, as with no server
    const wf = useWorkflow('task', declared)
    expect(wf.byId(null)?.code).toBe('open')
    expect(wf.byId(undefined)?.code).toBe('open')
    expect(wf.byId(2)?.code).toBe('done')
  })
})
