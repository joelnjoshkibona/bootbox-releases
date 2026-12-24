import { flatten, isLocked, place, rolesSeeing, rolesWith, type MenuRow } from '@/modules/menus/pages/menus'
import { describe, expect, it } from 'vitest'

const row = (id: number, title: string, extra: Partial<MenuRow> = {}): MenuRow => ({ id, uuid: `m${id}`, title, icon: null, url: title.toLowerCase(), permission: null, parent_id: null, position: id, is_active: true, group_label: null, display_mode: null, animation: 'default', ...extra })
const tree: MenuRow[] = [
  row(1, 'Forms', { permission: 'Forms.list' }),
  row(2, 'System', { url: null, display_mode: 'panel', children: [row(3, 'Logs', { parent_id: 2, permission: 'Logs.list', group_label: 'Monitoring' }), row(4, 'Media', { parent_id: 2, permission: ['Media.list'], group_label: 'Content' })] }),
  row(5, 'Tools', { url: null, display_mode: 'dropdown', children: [] }),
]

describe('menu management helpers', () => {
  it('flattens the API tree: parents then their children, with the one permission', () => {
    const items = flatten(tree)
    expect(items.map((i) => [i.id, i.parent_id])).toEqual([[1, null], [2, null], [3, 2], [4, 2], [5, null]])
    expect(items.find((i) => i.id === 4)!.perm).toBe('Media.list')
    expect(items.find((i) => i.id === 2)!.isParent).toBe(true)
    expect(items.find((i) => i.id === 5)!.isParent).toBe(true)
    expect(items.find((i) => i.id === 3)!.group_label).toBe('Monitoring')
  })

  it('locks Configuration only', () => {
    const items = flatten([...tree, row(6, 'Configuration', { url: null, display_mode: 'panel' })])
    expect(items.filter(isLocked).map((i) => i.title)).toEqual(['Configuration'])
  })

  it('places a link under a parent inside a group and back to the top level', () => {
    const items = flatten(tree)
    const under = place(items, 1, 2, 'Content', 0)
    expect(under.map((i) => [i.id, i.parent_id, i.group_label])).toEqual([[2, null, null], [3, 2, 'Monitoring'], [1, 2, 'Content'], [4, 2, 'Content'], [5, null, null]])
    const back = place(under, 1, null, null, 1)
    expect(back.filter((i) => i.parent_id === null).map((i) => i.id)).toEqual([2, 1, 5])
  })

  it('names the roles that hold a permission, or any of a parent\'s', () => {
    const roles = [{ uuid: 'a', name: 'Owner', permissions: ['Forms.list', 'Logs.list'] }, { uuid: 'b', name: 'Viewer', permissions: ['Forms.list'] }]
    expect(rolesWith(roles, 'Logs.list')).toEqual(['Owner'])
    expect(rolesWith(roles, '')).toEqual([])
    expect(rolesSeeing(roles, ['Logs.list', 'Media.list'])).toEqual(['Owner'])
  })

})
