import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n, languages } from '@/app/i18n'

/* Settings › Statuses: an admin renames, recolors, reorders and resets a workflow's statuses; codes never change,
   and every pill of the workflow follows at once. The API is a small fake that keeps what was saved. */
type Row = { id: number; code: string; label: string; labels: Record<string, string>; tone: string; sort_order: number; is_terminal: boolean }
const DEFAULTS: Row[] = [
  { id: 1, code: 'open', label: 'Open', labels: { sw: 'Wazi' }, tone: 'info', sort_order: 1, is_terminal: false },
  { id: 2, code: 'doing', label: 'Doing', labels: {}, tone: 'live', sort_order: 2, is_terminal: false },
  { id: 3, code: 'done', label: 'Done', labels: {}, tone: 'ok', sort_order: 3, is_terminal: true },
]
let rows: Row[] = []
let workflows = [{ key: 'task', name: 'Tasks', names: { sw: 'Kazi' } }]
const calls: [string, unknown][] = []
const ordered = () => [...rows].sort((a, b) => a.sort_order - b.sort_order).map((r) => ({ ...r }))

vi.mock('@/app/lib/api', async (orig) => {
  const real = await orig<typeof import('@/app/lib/api')>()
  return {
    ...real,
    api: vi.fn(async (path: string, opts?: { method?: string; body?: Partial<Row> }) => {
      calls.push([path, opts?.body])
      if (path === '/workflow-statuses/workflows') return { data: workflows }
      if (path === '/workflow-statuses') return { data: ordered() }
      if (path.endsWith('/reset')) {
        rows = DEFAULTS.map((r) => ({ ...r }))
        return { data: ordered() }
      }
      const id = Number(path.split('/').pop())
      Object.assign(rows.find((r) => r.id === id)!, opts?.body)
      return { data: ordered() }
    }),
  }
})

const { default: StatusesTab } = await import('@/modules/settings/pages/StatusesTab.vue')
const { StatusPill } = await import('@/components/app/status-pill')
const { apiContext } = await import('@/app/lib/api')
const { forgetWorkflow } = await import('@/app/lib/workflowStatuses')

const opts = { global: { plugins: [i18n] }, attachTo: document.body }
// one input per language on each row (a product may add languages): the English one comes first
const labels = (w: ReturnType<typeof mount>) => w.findAll('[data-status-row] input').filter((_, i) => i % languages.length === 0).map((x) => (x.element as HTMLInputElement).value)

beforeEach(() => {
  rows = DEFAULTS.map((r) => ({ ...r }))
  workflows = [{ key: 'task', name: 'Tasks', names: { sw: 'Kazi' } }]
  calls.length = 0
  apiContext.organization = 'kilima-retail'
  forgetWorkflow('task')
  i18n.global.locale.value = 'en'
  document.body.innerHTML = ''
})

describe('Settings › Statuses', () => {
  it('shows each status with its fixed code, and a rename sends only the label and reaches every pill', async () => {
    const tab = mount(StatusesTab, opts)
    const pill = mount(StatusPill, { props: { workflow: 'task', code: 'open' }, ...opts })
    await flushPromises()
    expect(tab.findAll('[data-status-row] code').map((c) => c.text())).toEqual(['open', 'doing', 'done'])
    expect(labels(tab)).toEqual(['Open', 'Doing', 'Done'])

    const input = tab.find('[data-status-row] input')
    await input.setValue('To do')
    await input.trigger('change')
    await flushPromises()
    expect(calls.at(-1)).toEqual(['/workflow-statuses/task/1', { label: 'To do' }])
    expect(pill.text()).toBe('To do')
  })

  it("each of the product's other languages has its input, named by the language, and saves only that language", async () => {
    const tab = mount(StatusesTab, opts)
    await flushPromises()
    const sw = tab.find('[aria-label="Kiswahili for open"]')
    expect((sw.element as HTMLInputElement).value).toBe('Wazi')
    expect(sw.attributes('placeholder')).toBe('Kiswahili')
    await sw.setValue('Kufanya')
    await sw.trigger('change')
    await flushPromises()
    expect(calls.at(-1)).toEqual(['/workflow-statuses/task/1', { labels: { sw: 'Kufanya' } }])
  })

  it('an emptied label is not sent: the saved one comes back', async () => {
    const tab = mount(StatusesTab, opts)
    await flushPromises()
    const input = tab.find('[data-status-row] input')
    await input.setValue('  ')
    await input.trigger('change')
    await flushPromises()
    expect(calls.some(([, body]) => body && 'label' in (body as object))).toBe(false)
    expect(labels(tab)[0]).toBe('Open')
  })

  it('moving a status down numbers the statuses again in their new order', async () => {
    const tab = mount(StatusesTab, opts)
    await flushPromises()
    await tab.find('[aria-label="Move Open down"]').trigger('click')
    await flushPromises()
    expect(labels(tab)).toEqual(['Doing', 'Open', 'Done'])
    expect(calls.filter(([p]) => /\/task\/\d+$/.test(p)).map(([p, b]) => [p, b])).toEqual([
      ['/workflow-statuses/task/2', { sort_order: 1 }],
      ['/workflow-statuses/task/1', { sort_order: 2 }],
    ])
    expect(tab.find('[aria-label="Move Doing up"]').attributes('disabled')).toBeDefined() // the first can't go up
  })

  it('Reset to defaults brings back the words and order', async () => {
    rows[0].label = 'To do'
    rows[0].sort_order = 9
    const tab = mount(StatusesTab, opts)
    await flushPromises()
    expect(labels(tab)).toEqual(['Doing', 'Done', 'To do'])
    await tab.find('[data-statuses-reset]').trigger('click')
    await flushPromises()
    expect(labels(tab)).toEqual(['Open', 'Doing', 'Done'])
  })

  it('read-only: nothing moves and there is no Reset; with no workflow it says where statuses come from', async () => {
    const ro = mount(StatusesTab, { props: { readOnly: true }, ...opts })
    await flushPromises()
    expect(ro.find('[data-statuses-reset]').exists()).toBe(false)
    const controls = ro.findAll('[data-status-row] [aria-label^="Move"], [data-status-row] input')
    expect(controls).toHaveLength(3 * (2 + languages.length)) // each row: up, down and a label per language
    expect(controls.every((b) => b.attributes('disabled') !== undefined)).toBe(true)

    workflows = []
    const none = mount(StatusesTab, opts)
    await flushPromises()
    expect(none.find('[data-statuses-none]').text()).toContain('module.json')
  })
})
