import { createPinia } from 'pinia'
import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { computed, nextTick, ref } from 'vue'
import { csvCell, exportFileName, foldColumns, ListCard, ListRows, ListShare, metaLine, toCsv, useQuickFilter, type ListColumn } from '@/components/app/list-card'
import { useClientList } from '@/components/app/list-toolbar'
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
  { key: 'n', label: 'Name', identity: true, priority: 1, min: 180, sort: 'n', text: (r) => r.n },
  { key: 'k', label: 'Kind', priority: 3, min: 90, fold: 'badge', text: (r) => `Kind ${r.k.toUpperCase()}` },
  { key: 'note', label: 'Note', priority: 4, min: 160, fold: 'meta', text: (r) => r.note },
  { key: 'state', label: 'State', status: true, priority: 2, min: 100, text: (r) => (r.v > 50 ? 'High' : 'Normal'), variant: (r) => (r.v > 50 ? 'warning' : 'secondary') },
  { key: 'v', label: 'Value', hero: true, priority: 1, min: 90, sort: 'v', sub: 'units', text: (r) => r.v },
]
const keys = (cs: { key: string }[]) => cs.map((c) => c.key)

describe('foldColumns', () => {
  it('folds the highest priority number first; identity and hero never fold', () => {
    // need with all five at 700: 32+16+16 + 280 (40%) + 90+160+100+90 + 4*16 = 848 > 700 → note (4) folds → 672 fits
    expect(keys(foldColumns(700, cols).folded)).toEqual(['note'])
    // narrower: then kind (3)
    expect(keys(foldColumns(600, cols).folded)).toEqual(['k', 'note'])
    const narrow = foldColumns(360, cols)
    expect(keys(narrow.liveCols)).toEqual(['n', 'v'])
    expect(keys(narrow.folded)).toEqual(['state', 'k', 'note']) // lowest priority number first
    expect(narrow.statusF?.key).toBe('state') // status folds right, above the hero
    expect(keys(narrow.badgeF)).toEqual(['k']) // to the title line
    expect(keys(narrow.metaF)).toEqual(['note']) // to the meta line
  })

  it('fills the meta line while two lines hold it, then "+N more"', () => {
    const metaCols: ListColumn<Row>[] = [
      { key: 'a', label: 'A', priority: 2, text: () => 'aaaa' },
      { key: 'b', label: 'B', priority: 3, text: () => 'bbbbbbbbbbbbbbbb' },
      { key: 'c', label: 'C', priority: 4, text: () => '' },
      { key: 'd', label: 'D', priority: 5, text: () => 'dd' },
    ]
    const len = (s: string) => s.length * 10
    const m = metaLine(ROWS[0], { metaF: metaCols, cap: 150 }, 'base', len)
    expect(m.parts).toEqual(['base', 'aaaa']) // "base · aaaa" = 11 chars = 110 ≤ 150; adding b overflows
    expect(keys(m.rest)).toEqual(['b', 'd']) // empty values are skipped; once one overflows the rest go to the strip
    expect(metaLine(ROWS[0], { metaF: metaCols, cap: 1000 }, '', len).parts).toEqual(['aaaa', 'bbbbbbbbbbbbbbbb', 'dd'])
  })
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

  it('folds by its own width: folded badge on the title line, status above the hero, "+N more" opens the strip', async () => {
    const w = mount(ListRows<Row>, { props: { columns: cols, rows: ROWS, baseMeta: (r: Row) => `Sample ${r.id}` }, global })
    ;(w.vm as unknown as { width: number }).width = 360
    await nextTick()
    const row = w.find('[data-list-row]')
    expect(row.attributes('style')).toContain('grid-template-columns: minmax(180px,1fr) 90px 16px')
    expect(row.text()).toContain('Kind A')
    expect(row.text()).toContain('Normal')
    expect(row.text()).toContain('Sample 1 · Within range') // two lines hold the base meta and the note
    ;(w.vm as unknown as { width: number }).width = 330
    await nextTick()
    // tight with under 170px beside the hero: status and hero go on a line under the title, no right-hand column
    expect(w.find('[data-list-row]').attributes('style')).toContain('grid-template-columns: minmax(0,1fr) 16px')
    expect(w.find('[data-list-stack]').text()).toContain('Normal')
    expect(w.find('[data-list-stack]').text()).toContain('12')
    expect(w.find('[data-list-row]').text()).toContain('Within range') // the name keeps the width, so the note still fits
    ;(w.vm as unknown as { width: number }).width = 200
    await nextTick()
    // narrower still: the note no longer fits, so "+1 more" opens the strip, not the row
    expect(w.find('[data-list-row]').text()).not.toContain('Within range')
    const more = w.findAll('button').find((b) => b.text() === '+1 more')!
    await more.trigger('click')
    expect(w.find('[data-list-more]').text()).toContain('NoteWithin range')
    expect(more.text()).toBe('Show less')
    expect(w.emitted('open')).toBeUndefined()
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

  it('Import only for users who hold the module\'s import permission, never while viewing as someone', async () => {
    const pinia = createPinia()
    const { useAuthStore } = await import('@/app/stores/auth')
    const g = { plugins: [i18n, pinia] }
    const auth = useAuthStore(pinia)
    const importOf = { module: 'Tasks', noun: 'Tasks' }
    expect(mount(ListShare, { props: { importOf }, global: g }).find('[data-testid="list-import"]').exists()).toBe(false)
    auth.permissions = ['Tasks.import']
    expect(mount(ListShare, { props: { importOf }, global: g }).find('[data-testid="list-import"]').exists()).toBe(true)
    auth.viewAs = { mode: 'role' } as unknown as typeof auth.viewAs
    expect(mount(ListShare, { props: { importOf }, global: g }).find('[data-testid="list-import"]').exists()).toBe(false)
  })

  it('CSV cells are quoted and formulas neutralised; the parent goes into the file name', () => {
    expect(toCsv([['Name', 'Note'], ['Amina "AJ"', '=SUM(A1)'], [-3, '+2 granted'], [null, '@x']])).toBe('"Name","Note"\n"Amina ""AJ""","\'=SUM(A1)"\n"-3","\'+2 granted"\n"","\'@x"')
    expect(csvCell(12.5)).toBe('"12.5"')
    expect(exportFileName('users', 'Shop / Kariakoo', new Date(2026, 9, 15))).toBe('Shop Kariakoo - users - 2026-10-15.csv')
    expect(exportFileName('roles', undefined, new Date(2026, 0, 5))).toBe('roles - 2026-01-05.csv')
  })
})
