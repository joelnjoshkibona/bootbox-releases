import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { SortableTree, moveItem, normalize, orderOf, stepItem, type SortableItem } from '@/components/app/sortable-tree'
import { buildTree, flattenTree } from '@/app/lib/tree'
import { i18n } from '@/app/i18n'

const global = { plugins: [i18n] }

const rows = [
  { id: 1, parent_id: null, name: 'Kilima' },
  { id: 2, parent_id: 1, name: 'North' },
  { id: 3, parent_id: 2, name: 'Arusha' },
  { id: 4, parent_id: 2, name: 'Moshi' },
  { id: 5, parent_id: 1, name: 'Coast' },
]

describe('tree helpers', () => {
  it('treats a row with a missing or self parent as a root and ignores cycles', () => {
    const t = buildTree([{ id: 1, parent_id: 9 }, { id: 2, parent_id: 2 }, { id: 3, parent_id: 1 }])
    expect(t.roots).toEqual([1, 2])
    expect(t.parents).toEqual([1])
  })

  it('keeps matches plus ancestors in filtering mode and dims the ancestors', () => {
    const tree = buildTree(rows)
    const out = flattenTree(tree, { open: new Set(), filtering: true, isMatch: (r) => r.name === 'Moshi' })
    expect(out.map((n) => [n.row.name, n.depth, n.dim])).toEqual([['Kilima', 0, true], ['North', 1, true], ['Moshi', 2, false]])
  })
})

describe('sortable model', () => {
  const items: SortableItem[] = [
    { id: 'a', parent_id: null },
    { id: 'b', parent_id: null, is_parent: true },
    { id: 'b1', parent_id: 'b', group_label: 'One' },
    { id: 'b2', parent_id: 'b', group_label: 'Two' },
    { id: 'c', parent_id: null, is_parent: true },
    { id: 'c1', parent_id: 'c', group_label: 'Three' },
  ]
  const ids = (l: SortableItem[]) => l.map((i) => `${i.parent_id ?? ''}>${i.id}`)

  it('reorders parents with their children and never nests a parent', () => {
    expect(ids(moveItem(items, 'a', { parent_id: null, index: 2 }))).toEqual(['>b', 'b>b1', 'b>b2', '>c', 'c>c1', '>a'])
    expect(moveItem(items, 'a', { parent_id: 'b', index: 0 })).toEqual(normalize(items))
  })

  it('moves a child across parents and adopts the neighboring group', () => {
    const out = moveItem(items, 'b1', { parent_id: 'c', index: 1 })
    expect(ids(out)).toEqual(['>a', '>b', 'b>b2', '>c', 'c>c1', 'c>b1'])
    expect(out.find((i) => i.id === 'b1')?.group_label).toBe('Three')
    expect(moveItem(items, 'b1', { parent_id: null, index: 0 })).toEqual(normalize(items))
  })

  it('emits positions among siblings', () => {
    expect(orderOf(items).map((o) => [o.id, o.parent_id, o.position])).toEqual([['a', null, 0], ['b', null, 1], ['b1', 'b', 0], ['b2', 'b', 1], ['c', null, 2], ['c1', 'c', 0]])
  })

  it('steps with the keyboard rules: swap at top level, cross into the neighbor parent at the ends', () => {
    expect(ids(stepItem(items, 'b', 1)).join()).toBe('>a,>c,c>c1,>b,b>b1,b>b2')
    expect(stepItem(items, 'a', -1)).toEqual(normalize(items))
    expect(ids(stepItem(items, 'b2', 1)).join()).toBe('>a,>b,b>b1,>c,c>b2,c>c1')
    expect(ids(stepItem(items, 'c1', -1)).join()).toBe('>a,>b,b>b1,b>b2,b>c1,>c')
    expect(stepItem(items, 'b1', -1, (i) => i.id !== 'a')).toEqual(normalize(items))
  })
})

describe('SortableTree', () => {
  const items: SortableItem[] = [
    { id: 'a', parent_id: null, title: 'Forms' },
    { id: 'b', parent_id: null, title: 'Access', is_parent: true },
    { id: 'b1', parent_id: 'b', title: 'Users' },
    { id: 'b2', parent_id: 'b', title: 'Roles' },
  ]
  const slots = { row: '<template #row="{ item }"><span class="t">{{ item.title }}</span></template>' }
  const titles = (w: ReturnType<typeof mount>) => w.findAll('.t').map((t) => t.text())

  it('keyboard: Enter picks up, arrows move, Enter drops and emits the new order', async () => {
    const w = mount(SortableTree, { props: { items }, slots, global, attachTo: document.body })
    const grip = () => w.get('[data-grip="b2"]')
    await grip().trigger('keydown', { key: 'Enter' })
    expect(grip().attributes('aria-pressed')).toBe('true')
    await grip().trigger('keydown', { key: 'ArrowUp' })
    await flushPromises()
    expect(titles(w)).toEqual(['Forms', 'Access', 'Roles', 'Users'])
    expect(w.emitted('reorder')).toBeUndefined()
    await grip().trigger('keydown', { key: 'Enter' })
    expect(w.emitted('reorder')?.[0][0]).toEqual([
      { id: 'a', parent_id: null, position: 0 },
      { id: 'b', parent_id: null, position: 1 },
      { id: 'b2', parent_id: 'b', position: 0 },
      { id: 'b1', parent_id: 'b', position: 1 },
    ])
    expect(w.get('[role="status"]').text()).toContain('dropped')
    w.unmount()
  })

  it('keyboard: Escape cancels and restores the order without emitting', async () => {
    const w = mount(SortableTree, { props: { items }, slots, global, attachTo: document.body })
    await w.get('[data-grip="a"]').trigger('keydown', { key: ' ' })
    await w.get('[data-grip="a"]').trigger('keydown', { key: 'ArrowDown' })
    await flushPromises()
    expect(titles(w)[0]).toBe('Access')
    await w.get('[data-grip="a"]').trigger('keydown', { key: 'Escape' })
    expect(titles(w)).toEqual(['Forms', 'Access', 'Users', 'Roles'])
    expect(w.emitted('reorder')).toBeUndefined()
    w.unmount()
  })

  it('pointer: only an armed grip makes a row draggable; dragging a parent over another reorders live and emits on drop', async () => {
    const w = mount(SortableTree, { props: { items }, slots, global, attachTo: document.body })
    const rowOf = (id: string) => w.get(`[data-grip="${id}"]`).element.parentElement as HTMLElement
    const rowA = w.findAll('div.relative').find((d) => d.element === rowOf('a'))!
    const rowB = w.findAll('div.relative').find((d) => d.element === rowOf('b'))!
    expect(rowA.attributes('draggable')).toBe('false')
    await w.get('[data-grip="a"]').trigger('pointerdown')
    expect(rowA.attributes('draggable')).toBe('true')
    await rowA.trigger('dragstart', { dataTransfer: { setData() {}, effectAllowed: '' } })
    await rowB.trigger('dragover', { clientY: 5 })
    expect(titles(w)).toEqual(['Access', 'Users', 'Roles', 'Forms'])
    expect(w.emitted('reorder')).toBeUndefined()
    await w.get('ul').trigger('drop')
    await rowA.trigger('dragend')
    expect(w.emitted('reorder')).toHaveLength(1)
    expect((w.emitted('reorder') as unknown[][])[0][0]).toMatchObject([{ id: 'b', position: 0 }, { id: 'b1' }, { id: 'b2' }, { id: 'a', position: 1 }])
    w.unmount()
  })

  it('pointer: a drag that ends without a drop (Escape) restores the order', async () => {
    const w = mount(SortableTree, { props: { items }, slots, global, attachTo: document.body })
    const rows = w.findAll('div.relative')
    await rows[0].trigger('dragstart', { dataTransfer: { setData() {}, effectAllowed: '' } })
    await rows[1].trigger('dragover', { clientY: 5 })
    await rows[0].trigger('dragend')
    expect(titles(w)).toEqual(['Forms', 'Access', 'Users', 'Roles'])
    expect(w.emitted('reorder')).toBeUndefined()
    w.unmount()
  })
})
