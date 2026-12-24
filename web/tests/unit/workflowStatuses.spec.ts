import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '@/app/i18n'

/* Workflow statuses on the web: a workflow's statuses come once per organization; the pill shows the label (Swahili in Swahili),
   the tone's dot and fill, and a muted raw code for a code it does not know. */
const calls: unknown[] = []
vi.mock('@/app/lib/api', async (orig) => {
  const real = await orig<typeof import('@/app/lib/api')>()
  return {
    ...real,
    api: vi.fn(async (path: string, opts: unknown) => {
      calls.push([path, opts])
      return {
        data: [
          { id: 7, code: 'open', label: 'Open', labels: { sw: 'Wazi' }, tone: 'info', sort_order: 1, is_terminal: false },
          { id: 8, code: 'done', label: 'Done', labels: {}, tone: 'ok', sort_order: 2, is_terminal: true },
        ],
      }
    }),
  }
})

const { StatusPill } = await import('@/components/app/status-pill')
const { apiContext } = await import('@/app/lib/api')
const { forgetWorkflow, useWorkflow } = await import('@/app/lib/workflowStatuses')

beforeEach(() => {
  calls.length = 0
  apiContext.organization = 'kilima-retail'
  forgetWorkflow('task')
  i18n.global.locale.value = 'en'
})

describe('workflow statuses', () => {
  it('asks once per organization and finds a status by id or code', async () => {
    const a = useWorkflow('task')
    const b = useWorkflow('task')
    await flushPromises()
    expect(calls).toEqual([['/workflow-statuses', { query: { workflow: 'task' } }]])
    expect(a.byId(8)?.code).toBe('done')
    expect(b.byCode('open')?.id).toBe(7)
    apiContext.organization = 'pwani-agro'
    useWorkflow('task')
    await flushPromises()
    expect(calls).toHaveLength(2)
  })

  it('draws the label and tone, Swahili in Swahili, and a muted raw code when the code is unknown', async () => {
    const open = mount(StatusPill, { props: { workflow: 'task', code: 'open' }, global: { plugins: [i18n] } })
    const odd = mount(StatusPill, { props: { workflow: 'task', code: 'archived' }, global: { plugins: [i18n] } })
    await flushPromises()
    expect(open.text()).toBe('Open')
    expect(open.html()).toContain('bg-c3')
    expect(odd.text()).toBe('archived')
    expect(odd.html()).toContain('bg-muted')
    i18n.global.locale.value = 'sw'
    await flushPromises()
    expect(open.text()).toBe('Wazi')
  })
})
