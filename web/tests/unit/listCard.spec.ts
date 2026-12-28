import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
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
    // need with all five at 720: 32 + 360 (half) + 90+160+100+90 + 4*16 = 896 > 720 → note (4) folds → 720 fits
    expect(keys(foldColumns(720, cols).folded)).toEqual(['note'])
    // narrower: then kind (3)
    expect(keys(foldColumns(620, cols).folded)).toEqual(['k', 'note'])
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

describe('foldColumns: nothing is cut, the width goes where the words are', () => {
  interface Perm {
    id: string
    name: string
    group: string
    note: string
    code: string
    state: string
  }
  const LONG = 'Stock counts, adjustments and write-offs at every warehouse and branch'
  const PERMS: Perm[] = [
    { id: '1', name: 'Edit', group: LONG, note: 'Asks for a second pair of eyes before it saves', code: 'stock.edit', state: 'Active' },
    { id: '2', name: 'View', group: 'Stock transfers between branches', note: 'Read only', code: 'stock.view', state: 'Waiting for review' },
  ]
  const per = (s: string) => s.length * 6 // the meta measure: 6px a character at 12px
  const name: ListColumn<Perm> = { key: 'name', label: 'Name', identity: true, priority: 1, min: 200, text: (r) => r.name }
  const group: ListColumn<Perm> = { key: 'group', label: 'Module', priority: 2, min: 140, text: (r) => r.group }
  const note: ListColumn<Perm> = { key: 'note', label: 'Note', priority: 3, min: 100, text: (r) => r.note }
  const code: ListColumn<Perm> = { key: 'code', label: 'Code', priority: 4, min: 120, fold: 'more', mono: true, text: (r) => r.code }
  const state: ListColumn<Perm> = { key: 'state', label: 'State', status: true, priority: 2, min: 100, text: (r) => r.state }
  const fold = (w: number, cs: ListColumn<Perm>[]) => foldColumns(w, cs, { rows: PERMS, measure: per })

  it("short names give the identity's half away: a column that folded before keeps its cell", () => {
    // at 560px half is 280px; the names (here the header, "Name") take 52px, so the identity's own min (200) decides
    expect(keys(foldColumns(560, [name, group, code]).folded)).toEqual(['code']) // unmeasured, the half still holds
    expect(keys(fold(560, [name, group, code]).folded)).toEqual([])
  })

  it("a long group takes the spare width up to 300px; the identity keeps the rest, never below its min where there is room", () => {
    const L = fold(1200, [name, group, code])
    expect(L.grow).toEqual({ group: 160, code: 0 }) // the group wants 300px (its min is 140); the code fits its min
    expect(L.tpl).toBe('minmax(200px,1fr) 300px 120px')
    // the meta line's cap is two lines of the identity as it now is: 1200 less the others (324) and what it gave (160)
    expect(L.cap).toBe((1200 - 324 - 160 - 52) * 2 - 76)
  })

  it('not enough for all: each column gets its share in proportion, and the identity gives away its min down to its names', () => {
    // the group wants 160 more, the note 200 more; 536px leaves 180 beyond the others and the names' 52px
    const L = fold(536, [name, group, note])
    expect(L.grow).toEqual({ group: 80, note: 100 })
    expect(L.tpl).toBe('minmax(52px,1fr) 220px 200px')
    const px = L.tpl.match(/\d+(?=px(?!,))/g)!.map(Number).reduce((s, x) => s + x, 0)
    expect(px + 52 + 32 + 2 * 16).toBe(536) // header and rows fill the card exactly: nothing past its edge
  })

  it('a folded status takes the widest pill on the page, the same on every row, never max-content', () => {
    const L = fold(340, [name, state])
    expect(L.statusF?.key).toBe('state')
    expect(L.tpl).toBe(`minmax(0,1fr) ${'Waiting for review'.length * 6 + 30}px`)
    expect(fold(1200, [name, group, state]).tpl).not.toContain('max-content')
  })

  it('on a phone the number sits under the title at the right edge, whatever the list has beside it', () => {
    const total: ListColumn<Perm> = { key: 'total', label: 'Total', hero: true, priority: 1, min: 90, text: (r) => (r === PERMS[0] ? '100,000,000,000' : '7') }
    const phone = (cs: ListColumn<Perm>[], actions = false) => foldColumns(360, cs, { rows: PERMS, measure: per, actions, actionsWidth: 40 })
    // beside the status; the title's own cell is the only one, though a name of four letters would fit beside the number
    expect(phone([name, state, total])).toMatchObject({ stack: true, tpl: 'minmax(0,1fr)', under: { on: true, share: false, reach: 0 } })
    // with actions, the lines under the title go on under them to the card's edge
    expect(phone([name, state, total], true)).toMatchObject({ actTop: true, tpl: 'minmax(0,1fr) 40px', under: { on: true, reach: 56 } })
    // no status: beside the meta line, where one very large number costs only its own row
    const L = phone([name, note, total])
    expect(L.under).toMatchObject({ share: true })
    const short = { ...L, cap: 0 }
    expect(metaLine(PERMS[0], short, 'base', per).rest).toHaveLength(1)
    expect(metaLine(PERMS[1], short, 'base', per).rest).toHaveLength(0)
    // a wide card keeps its columns
    expect(foldColumns(1200, [name, state, total], { rows: PERMS, measure: per })).toMatchObject({ stack: false, under: { on: false } })
  })

  it('a number is never broken over two lines: its column holds the longest one, and other columns fold for it', () => {
    const total: ListColumn<Perm> = { key: 'total', label: 'Total', hero: true, priority: 1, min: 90, text: (r) => (r === PERMS[0] ? 'TZS 100,000,000,000' : '7') }
    const paid: ListColumn<Perm> = { ...total, key: 'paid', label: 'Paid', hero: undefined, right: true, priority: 2 }
    const longest = '100,000,000,000'.length * 6 * (14 / 12) // as drawn at 14px
    let wide = 0
    for (let w = 320; w <= 1200; w += 10) {
      const L = fold(w, [name, note, code, paid, total])
      const cells = L.tpl.split(' ').slice(1)
      L.gridCols.slice(1).forEach((c, i) => {
        if (!c.hero && !c.right) return
        wide++
        expect(parseInt(cells[i]!), `${c.key} at ${w}px`).toBeGreaterThanOrEqual(longest)
      })
    }
    expect(wide).toBeGreaterThan(50)
  })

  it('ListCard and ListRows have no truncate, ellipsis or line clamp in their source', () => {
    for (const f of ['ListCard.vue', 'ListRows.vue']) expect(readFileSync(resolve(__dirname, '../../src/components/app/list-card', f), 'utf8')).not.toMatch(/\btruncate\b|line-clamp|text-ellipsis/)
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

  it('folds by its own width: folded badge on the title line, status and number under the title on a phone, "+N more" opens the strip', async () => {
    const w = mount(ListRows<Row>, { props: { columns: cols, rows: ROWS, baseMeta: (r: Row) => `Sample ${r.id}` }, global })
    ;(w.vm as unknown as { width: number }).width = 480
    await nextTick()
    const row = w.find('[data-list-row]')
    expect(row.attributes('style')).toContain('grid-template-columns: minmax(180px,1fr) 100px 90px')
    expect(row.text()).toContain('Kind A')
    expect(row.text()).toContain('Normal')
    expect(row.text()).toContain('Sample 1 · Within range') // two lines hold the base meta and the note
    ;(w.vm as unknown as { width: number }).width = 330
    await nextTick()
    // a phone: the title has the row, the status and the number sit under it, the number at the right
    expect(w.find('[data-list-row]').attributes('style')).toContain('grid-template-columns: minmax(0,1fr);')
    expect(w.find('[data-list-stack]').text()).toContain('Normal')
    expect(w.find('[data-list-stack]').text()).toContain('12')
    expect(w.find('[data-list-row]').text()).toContain('Within range') // the name keeps the width, so the note still fits
    ;(w.vm as unknown as { width: number }).width = 160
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

  it('Import only for users who hold the module\'s import permission, never while viewing as someone or with Reports switched off', async () => {
    const pinia = createPinia()
    const { useAuthStore } = await import('@/app/stores/auth')
    const g = { plugins: [i18n, pinia] }
    const auth = useAuthStore(pinia)
    const importOf = { module: 'Tasks', noun: 'Tasks' }
    expect(mount(ListShare, { props: { importOf }, global: g }).find('[data-testid="list-import"]').exists()).toBe(false)
    auth.permissions = ['Tasks.import']
    expect(mount(ListShare, { props: { importOf }, global: g }).find('[data-testid="list-import"]').exists()).toBe(true)
    auth.user = { features: { reports: false } } as unknown as typeof auth.user
    expect(mount(ListShare, { props: { importOf }, global: g }).find('[data-testid="list-import"]').exists()).toBe(false)
    auth.user = { features: { reports: true } } as unknown as typeof auth.user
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
