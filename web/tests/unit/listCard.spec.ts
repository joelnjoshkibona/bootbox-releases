import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { createPinia } from 'pinia'
import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { computed, defineComponent, h, nextTick, ref } from 'vue'
import { useAuthStore } from '@/app/stores/auth'
import { csvCell, chosenColumns, exportFileName, fitColumns, ListCard, ListRows, ListShare, toCsv, useListColumns, useQuickFilter, type ListColumn } from '@/components/app/list-card'
import ListViewDialog from '@/components/app/list-card/ListViewDialog.vue'
import { useClientList } from '@/components/app/list-toolbar'
import { DropdownMenu } from '@/components/ui/dropdown-menu'
import { i18n } from '@/app/i18n'

const toastSpy = vi.hoisted(() => vi.fn())
vi.mock('@/components/app/toast', () => ({ toast: toastSpy }))

const global = { plugins: [i18n, createPinia()] }

interface Row {
  id: string
  n: string
  k: string
  v: number
  note: string
}
const ROWS: Row[] = [
  { id: '1', n: 'Alpha', k: 'a', v: 12, note: 'Within range' },
  { id: '2', n: 'Bravo', k: 'b', v: 88, note: 'Above target' },
]
const cols: ListColumn<Row>[] = [
  { key: 'n', label: 'Name', identity: true, priority: 1, sort: 'n', text: (r) => r.n },
  { key: 'k', label: 'Kind', priority: 3, fold: 'badge', text: (r) => `Kind ${r.k.toUpperCase()}` },
  { key: 'note', label: 'Note', priority: 4, text: (r) => r.note },
  { key: 'state', label: 'State', status: true, priority: 2, text: (r) => (r.v > 50 ? 'High' : 'Normal'), variant: (r) => (r.v > 50 ? 'warning' : 'secondary') },
  { key: 'v', label: 'Value', hero: true, priority: 1, sort: 'v', text: (r) => r.v },
]
const keys = (cs: { key: string }[]) => cs.map((c) => c.key)

describe('the columns that fit', () => {
  const widths = { n: 200, k: 90, note: 160, state: 100, v: 90 } // 640 in all
  const at = (room: number, extra = {}) => fitColumns(cols, widths, room, extra)

  it('the highest priority number goes first; the name and the number always stay', () => {
    expect(keys(at(640).folded)).toEqual([])
    expect(keys(at(639).folded)).toEqual(['note'])
    expect(keys(at(470).folded)).toEqual(['k', 'note']) // the most important first
    expect(keys(at(120).live)).toEqual(['n', 'v'])
  })

  it('of columns with the same priority the last goes first, so a status before the dates stays', () => {
    const even = cols.map((c) => ({ ...c, priority: 2 }))
    expect(keys(fitColumns(even, widths, 639).live)).toEqual(['n', 'k', 'note', 'v'])
    expect(keys(fitColumns(even, widths, 530).live)).toEqual(['n', 'k', 'v'])
  })

  it("the row's buttons, the ticks and the arrow of compact rows take their room", () => {
    expect(keys(at(660, { fixed: 40 }).folded)).toEqual(['note'])
    // once one column folds the arrow needs 32px as well, which costs the next column
    expect(keys(at(500).folded)).toEqual(['note'])
    expect(keys(at(500, { whenFolded: 32 }).folded)).toEqual(['k', 'note'])
  })

  it("one very long name wraps instead of taking the other columns' room", () => {
    const L = fitColumns(cols, { ...widths, n: 2000 }, 900)
    expect(keys(L.folded)).toEqual([])
    expect(L.nameMax).toBeLessThan(900 - 440)
  })

  it('on a phone a long name comes first: a column goes before the name needs a third line', () => {
    const phone = (n: number) => keys(fitColumns(cols.filter((c) => c.key !== 'v'), { ...widths, n }, 366, { nameFirst: 52 }).folded)
    expect(phone(180)).toEqual(['note']) // the status and the kind stay beside a short name
    expect(phone(420)).toEqual(['state', 'k', 'note'])
  })
})

describe("a user's own columns", () => {
  it('hides and orders them; once ordered, the last ones go behind "+N more" first', () => {
    expect(keys(chosenColumns(cols, { off: ['k', 'n'] }))).toEqual(['n', 'note', 'state', 'v']) // the name can't be hidden
    const mine = chosenColumns(cols, { order: ['note', 'v', 'state', 'k'] })
    expect(keys(mine)).toEqual(['n', 'note', 'v', 'state', 'k'])
    expect(keys(fitColumns(mine, { n: 200, k: 90, note: 160, state: 100, v: 90 }, 560).folded)).toEqual(['k']) // by the module's priorities it was the note
  })

  it('a column added after the user ordered theirs comes last; a flag always shows', () => {
    const more: ListColumn<Row>[] = [...cols, { key: 'new', label: 'New', priority: 2, text: () => 'x' }, { key: 'wait', label: 'Waiting', flag: true, priority: 9, text: () => 'Waiting' }]
    const mine = chosenColumns(more, { order: ['v', 'k', 'note', 'state'], off: ['wait'] })
    expect(keys(mine)).toEqual(['n', 'v', 'k', 'note', 'state', 'new', 'wait'])
  })
})

it('nothing in a list card is cut: no truncate, ellipsis or line clamp in its source', () => {
  for (const f of ['ListCard.vue', 'ListTable.vue', 'ListCards.vue', 'ListCell.ts']) expect(readFileSync(resolve(__dirname, '../../src/components/app/list-card', f), 'utf8')).not.toMatch(/\btruncate\b|line-clamp|text-ellipsis/)
})

describe('ListRows', () => {
  it('sorts by a header: same column flips the order, another starts ascending', async () => {
    const list = useClientList<Row>({ noun: 'rows', rows: ROWS, sorts: [{ value: 'n', label: 'Name', get: (r) => r.n }, { value: 'v', label: 'Value', get: (r) => r.v }], fields: [] })
    const w = mount(ListRows<Row>, { props: { columns: cols, rows: ROWS, list }, global })
    await w.get('button[aria-label="Sort by Name"]').trigger('click')
    expect(list.order.value).toBe('desc')
    await w.get('button[aria-label="Sort by Value"]').trigger('click')
    expect([list.sort.value, list.order.value]).toEqual(['v', 'asc'])
  })

  it('each user keeps their own view, columns and row height of a list, in this browser', async () => {
    const pinia = createPinia()
    const auth = useAuthStore(pinia)
    const as = async (uuid: string) => {
      auth.user = { uuid } as never
      await nextTick()
    }
    await as('amina')
    const list = useClientList<Row>({ noun: 'kept', rows: ROWS, sorts: [], fields: [] })
    const w = mount({ components: { ListCard, ListRows }, setup: () => ({ list, cols, ROWS }), template: '<ListCard :list="list"><ListRows :list="list" :rows="ROWS" :columns="cols" /></ListCard>' }, { global: { plugins: [i18n, pinia] } })
    const view = () => w.get('[data-view-is]').attributes('data-view-is')
    await nextTick()
    expect(view()).toBe('fit')
    const panel = mount(ListViewDialog, { props: { open: true, list, columns: cols }, global: { plugins: [i18n, pinia] } })
    await nextTick()
    document.querySelector<HTMLElement>('[data-testid=view-panel] [data-view=cards]')!.click()
    await nextTick()
    panel.unmount()
    expect(view()).toBe('cards')
    await as('omari')
    expect(view()).toBe('fit')
    await as('amina')
    expect(view()).toBe('cards')
    expect(Object.keys(JSON.parse(localStorage.getItem('bootbox.list-views')!))).toEqual(['view|amina|kept'])
    w.unmount()
  })

  it('a list of plain rows starts compact, until the user chooses', async () => {
    const list = { ...useClientList<Row>({ noun: 'plain', rows: ROWS, sorts: [], fields: [] }), compact: true }
    const w = mount(ListRows<Row>, { props: { columns: cols, rows: ROWS, list }, global })
    expect(w.find('.lt-compact').exists()).toBe(true)
    useListColumns(() => list).save({ compact: false })
    await nextTick()
    expect(w.find('.lt-roomy').exists()).toBe(true)
  })

  it('on a card: the status, the number and labeled lines; the first two, then "Show N more"', async () => {
    const extra = ['a', 'b', 'c', 'd'].map((key, i): ListColumn<Row> => ({ key, label: key.toUpperCase(), priority: 5 + i, text: () => `value ${key}` }))
    const list = useClientList<Row>({ noun: 'cards', rows: ROWS, sorts: [], fields: [] })
    const w = mount(ListRows<Row>, { props: { columns: [...cols, ...extra], rows: ROWS, list: { ...list, view: 'cards' } }, global })
    const card = w.find('[data-list-row]')
    expect(card.text()).toContain('Normal')
    expect(card.findAll('dt').map((x) => x.text())).toEqual(['Note', 'A'])
    await card.findAll('button').find((b) => b.text() === 'Show 3 more')!.trigger('click')
    expect(card.findAll('dd').map((x) => x.text())).toEqual(['Within range', 'value a', 'value b', 'value c', 'value d'])
    expect(w.emitted('open')).toBeUndefined()
    await card.trigger('click')
    expect(w.emitted('open')).toHaveLength(1)
  })
})

function clientList(extra: Partial<Parameters<typeof useClientList<Row>>[0]> = {}) {
  return useClientList<Row>({
    noun: 'samples',
    rows: ROWS,
    search: (r, q) => r.n.toLowerCase().includes(q),
    sorts: [{ value: 'n', label: 'Name', get: (r) => r.n }],
    fields: [{ key: 'k', label: 'Kind', type: 'select', options: [{ value: 'a', label: 'Kind A' }, { value: 'b', label: 'Kind B' }], get: (r) => r.k }],
    ...extra,
  })
}

describe('ListCard', () => {
  it('paging footer: only for a server list with something to page', async () => {
    const meta = ref({ total: 8, per_page: 10, current_page: 1, last_page: 1 })
    const pager = { meta: computed(() => meta.value), page: ref(1), perPage: ref(10), goToPage: vi.fn(), setPerPage: vi.fn() }
    const list = { ...clientList(), ...pager }
    const w = mount(ListCard, { props: { list }, global })
    expect(w.find('[role=navigation]').exists()).toBe(false)
    meta.value = { total: 84, per_page: 10, current_page: 1, last_page: 9 }
    await nextTick()
    expect(w.find('[role=navigation]').text()).toContain('1–10 of 84')
    expect(w.find('[role=navigation]').text()).toContain('Page 1 of 9')
    expect(mount(ListCard, { props: { list, footer: false }, global }).find('[role=navigation]').exists()).toBe(false)
    expect(mount(ListCard, { props: { list: clientList() }, global }).find('[role=navigation]').exists()).toBe(false)
  })
})

describe('useQuickFilter', () => {
  it('reads and writes one filter, keeping the others', () => {
    const list = clientList()
    const quick = useQuickFilter(list, 'k')
    expect(quick.value).toBe('all')
    quick.value = 'b'
    expect(list.filters.value).toEqual({ k: { operator: 'in', value: ['b'] } })
    expect(quick.value).toBe('b')
    list.setFilter('x', { operator: 'eq', value: '1' })
    list.setFilter('k', { operator: 'in', value: ['a', 'b'] })
    expect(quick.value).toBe('') // the dialog says more than one tab can: no tab is active
    quick.value = 'all'
    expect(list.filters.value).toEqual({ x: { operator: 'eq', value: '1' } })
  })
})

describe('ListShare and export', () => {
  beforeEach(() => toastSpy.mockReset())

  it('Import only for users who hold the module\'s import permission, never while viewing as someone or with Reports switched off', async () => {
    const pinia = createPinia()
    const { useAuthStore } = await import('@/app/stores/auth')
    const g = { plugins: [i18n, pinia] }
    const auth = useAuthStore(pinia)
    const importOf = { module: 'Tasks', noun: 'Tasks' }
    const offers = () => (mount(ListShare, { props: { importOf }, global: g }).findComponent(DropdownMenu).props('items') as { id?: string }[]).some((i) => i.id === 'import')
    expect(offers()).toBe(false)
    auth.permissions = ['Tasks.import']
    expect(offers()).toBe(true)
    auth.user = { features: { reports: false } } as unknown as typeof auth.user
    expect(offers()).toBe(false)
    auth.user = { features: { reports: true } } as unknown as typeof auth.user
    auth.viewAs = { mode: 'role' } as unknown as typeof auth.viewAs
    expect(offers()).toBe(false)
  })

  it('a page that writes its export inline gets it in the list\'s More menu, and the menu does not redraw for ever', async () => {
    const ran = vi.fn()
    let draws = 0
    const Page = defineComponent({
      setup() {
        const list = useClientList<{ n: string }>({ noun: 'samples', rows: [{ n: 'A' }], sorts: [{ value: 'n', label: 'Name', get: (r) => r.n }], fields: [], query: ref(''), search: () => true })
        return () => h(ListCard, { list }, { actions: () => { draws++; return h(ListShare, { exportFn: () => ran() }) }, default: () => null })
      },
    })
    const w = mount(Page, { global: { plugins: [i18n, createPinia()] } })
    await nextTick()
    const menu = w.findAllComponents(DropdownMenu).find((m) => m.find('[data-testid=list-more]').exists())!
    const items = menu.props('items') as { label?: string }[]
    expect(items.map((i) => i.label)).toEqual(['Export', 'Copy link to this view'])
    menu.vm.$emit('select', items[0])
    expect(ran).toHaveBeenCalledOnce()
    expect(draws).toBeLessThan(5)
  })

  it('CSV cells are quoted and formulas neutralised; the parent goes into the file name', () => {
    expect(toCsv([['Name', 'Note'], ['Amina "AJ"', '=SUM(A1)'], [-3, '+2 granted'], [null, '@x']])).toBe('"Name","Note"\n"Amina ""AJ""","\'=SUM(A1)"\n"-3","\'+2 granted"\n"","\'@x"')
    expect(csvCell(12.5)).toBe('"12.5"')
    expect(exportFileName('users', 'Shop / Kariakoo', new Date(2026, 9, 15))).toBe('Shop Kariakoo - users - 2026-10-15.csv')
    expect(exportFileName('roles', undefined, new Date(2026, 0, 5))).toBe('roles - 2026-01-05.csv')
  })
})
