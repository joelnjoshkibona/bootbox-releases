import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h, nextTick, ref } from 'vue'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { batchFilters, ListCard, ListRows, readBatchAnswer, useBatch, type BatchAction, type BatchController, type BatchRequest, type ListColumn } from '@/components/app/list-card'
import { useClientList } from '@/components/app/list-toolbar'
import { ModalHost } from '@/components/app/modal-host'
import { closeAll } from '@/app/composables/useModal'
import { i18n } from '@/app/i18n'
import { NotSavedYet } from '@/app/lib/held'
import { useAuthStore } from '@/app/stores/auth'

const toastSpy = vi.hoisted(() => vi.fn())
vi.mock('@/components/app/toast', () => ({ toast: toastSpy }))

interface Row {
  uuid: string
  name: string
}
const ROWS: Row[] = [
  { uuid: 'a', name: 'Amina' },
  { uuid: 'b', name: 'Omari' },
  { uuid: 'c', name: 'Rehema' },
]
const cols: ListColumn<Row>[] = [{ key: 'name', label: 'Name', identity: true, priority: 1, text: (r) => r.name }]

/** A page with one list and its batch mode, as a module writes it. */
function page(actions: BatchAction[], send: (r: BatchRequest) => Promise<unknown>, usable = () => true) {
  const q = ref('')
  let B!: BatchController
  let list!: ReturnType<typeof useClientList<Row>>
  const Page = defineComponent({
    setup() {
      list = useClientList<Row>({ noun: 'users', rows: ROWS, sorts: [{ value: 'name', label: 'Name', get: (r) => r.name }], fields: [], query: q, search: (r, s) => r.name.toLowerCase().includes(s) })
      B = useBatch(list, { noun: 'users', actions, usable, send: async (r) => readBatchAnswer(await send(r)) })
      return () => h(ListCard, { list }, { default: () => h(ListRows<Row>, { list, rows: list.rows.value, columns: cols, rowKey: (r: Row) => r.uuid, clickable: true, onOpen: opened }) })
    },
  })
  const w = mount(Page, { attachTo: document.body, global: { plugins: [i18n] } })
  return { w, q, B: () => B, list: () => list }
}

/** The entries of the list's More menu, and choosing one. */
const inMore = (w: ReturnType<typeof page>['w']) => {
  const menu = w.findAllComponents(DropdownMenu).find((m) => m.find('[data-testid=list-more]').exists())
  return { labels: (menu?.props('items') as MenuItem[] | undefined)?.map((i) => i.label) ?? [], pick: async (label: string) => { menu!.vm.$emit('select', (menu!.props('items') as MenuItem[]).find((i) => i.label === label)); await nextTick() } }
}

const opened = vi.fn()
const reinvite: BatchAction = { key: 'reinvite', label: 'Resend the invitation', icon: 'Send' }
const remove: BatchAction = { key: 'remove', label: 'Remove', danger: true, typeYes: true }

describe('batch mode', () => {
  let host: ReturnType<typeof mount>
  beforeEach(() => {
    setActivePinia(createPinia())
    toastSpy.mockClear()
    host = mount(ModalHost, { attachTo: document.body, global: { plugins: [i18n] } })
  })
  afterEach(() => {
    closeAll()
    host.unmount()
    document.body.innerHTML = ''
  })

  it('is off by default: no tick boxes, Select many rows only when an action may be used', async () => {
    const { w } = page([reinvite], vi.fn())
    expect(w.find('[data-tick]').exists()).toBe(false)
    expect(w.find('[data-list-row] [role=link]').text()).toBe(ROWS[0].name)
    expect(inMore(w).labels).toEqual(['Select many rows'])
    expect(inMore(page([{ ...reinvite, allowed: () => false }], vi.fn()).w).labels).toEqual([])
    expect(inMore(page([reinvite], vi.fn(), () => false).w).labels).toEqual([])
  })

  it('Select many rows turns it on: rows tick instead of opening, and are announced as checkboxes', async () => {
    const { w } = page([reinvite], vi.fn())
    await inMore(w).pick('Select many rows')
    expect(w.find('[data-testid=batch-bar]').exists()).toBe(true)
    expect(w.find('[data-list-row] [role=link]').exists()).toBe(false)
    const tick = (n: number) => w.findAll('[data-list-row] [role=checkbox]')[n]
    expect(tick(0).attributes('aria-checked')).toBe('false')
    await w.findAll('[data-list-row] > tr')[0].trigger('click')
    expect(tick(0).attributes('aria-checked')).toBe('true')
    await tick(1).trigger('keydown', { key: ' ' })
    expect(w.get('[data-testid=batch-count]').text()).toBe('2 ticked')
    expect(opened).not.toHaveBeenCalled()
  })

  it('Tick this page ticks every row; the ticked ids go to the server, skipped rows come back with why', async () => {
    const send = vi.fn(async () => ({ data: { done: 2, skipped: [{ uuid: 'c', label: 'Rehema', reason: 'already joined' }] } }))
    const { w, B } = page([reinvite], send)
    await inMore(w).pick('Select many rows')
    await w.get('[data-testid=batch-page]').trigger('click')
    expect(w.get('[data-testid=batch-count]').text()).toBe('3 ticked')
    await w.get('[data-testid=batch-action-reinvite]').trigger('click')
    await flushPromises()
    expect(send).toHaveBeenCalledWith({ action: 'reinvite', mode: 'ids', ids: ['a', 'b', 'c'], label: 'Resend the invitation' })
    expect(document.body.querySelector('[data-testid=batch-skipped]')?.textContent).toContain('already joined')
    expect(B().ids).toEqual(['c']) // what was skipped stays ticked
  })

  it('All that match is sent as the filter, never as ids, and a background run says so', async () => {
    const send = vi.fn(async () => ({ data: { uuid: 'run-1', type: 'bulk', status: 'pending' } }))
    const { w, q, B } = page([reinvite], send)
    q.value = 'a'
    await nextTick()
    await inMore(w).pick('Select many rows')
    await w.get('[data-testid=batch-all]').trigger('click')
    expect(w.get('[data-testid=batch-count]').text()).toBe('All 3 that match')
    await w.get('[data-testid=batch-action-reinvite]').trigger('click')
    await flushPromises()
    expect(send).toHaveBeenCalledWith({ action: 'reinvite', mode: 'filter', filters: { search: { operator: 'contains', value: 'a' } }, label: 'Resend the invitation' })
    expect(toastSpy.mock.calls.at(-1)?.[0]).toBe('Resend the invitation is running in the background')
    expect(B().on).toBe(false)
  })

  it('a delete asks first with the count and needs YES typed', async () => {
    const send = vi.fn(async () => ({ data: { done: 1, skipped: [] } }))
    const { w } = page([remove], send)
    await inMore(w).pick('Select many rows')
    await w.findAll('[data-list-row] > tr')[0].trigger('click')
    await w.get('[data-testid=batch-action-remove]').trigger('click')
    await flushPromises()
    expect(document.body.textContent).toContain('Remove: 1 users?')
    const confirm = document.body.querySelector('[data-testid=batch-confirm]') as HTMLButtonElement
    expect(confirm.disabled).toBe(true)
    const yes = document.body.querySelector('[data-testid=batch-yes]') as HTMLInputElement
    yes.value = 'YES'
    yes.dispatchEvent(new Event('input'))
    await nextTick()
    expect(confirm.disabled).toBe(false)
    confirm.click()
    await flushPromises()
    expect(send).toHaveBeenCalledOnce()
    expect(toastSpy.mock.calls.at(-1)?.[0]).toBe('Remove: 1 done')
  })

  it('changing the search clears the ticks with a toast; Esc ends batch mode', async () => {
    const { w, q, B } = page([reinvite], vi.fn())
    await inMore(w).pick('Select many rows')
    await w.findAll('[data-list-row] > tr')[0].trigger('click')
    q.value = 'om'
    await nextTick()
    expect(B().ids).toEqual([])
    expect(toastSpy.mock.calls.at(-1)?.[0]).toBe('Ticks cleared')
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await nextTick()
    expect(B().on).toBe(false)
    expect(w.find('[data-testid=batch-bar]').exists()).toBe(false)
  })

  it('batchFilters: the scope, the filters and the search, as the list endpoint reads them', () => {
    const f = batchFilters({ filters: ref({ status: { operator: 'in', value: [1] } }), search: ref(' ann '), scope: ref({ location_id: 4 }) } as never)
    expect(f).toEqual({ status: { operator: 'in', value: [1] }, location_id: { operator: 'eq', value: 4 }, search: { operator: 'contains', value: 'ann' } })
  })

  it('a batch whose action waits asks once, with no second confirmation, and ends when its request is sent', async () => {
    useAuthStore().user = { waits_for_approval: ['.remove'] } as never // the test's list has no endpoint
    const send = vi.fn().mockRejectedValueOnce(new NotSavedYet(false, 'closed')).mockRejectedValueOnce(new NotSavedYet(true, 'sent'))
    const { B } = page([remove], send)
    expect(B().actions[0]!.label).toBe('Request to remove')
    B().start(ROWS[0])
    await B().run(B().actions[0]!)
    expect([send.mock.calls.length, B().on, B().ids]).toEqual([1, true, ['a']]) // closed: the ticks stay
    await B().run(B().actions[0]!)
    expect([send.mock.calls[1]![0].label, B().on]).toEqual(['Remove', false])
    expect(toastSpy).not.toHaveBeenCalled()
  })
})
