import { describe, expect, it } from 'vitest'
import { menuVisible, visibleMenus, type MenuNode } from '@/components/app/sidebar/menu'

const MENUS: MenuNode[] = [
  { id: 'dash', title: 'Dashboard', route: '/dashboard' },
  { id: 'forms', title: 'Forms', route: '/forms', permission: 'Forms.list' },
  {
    id: 'access', title: 'Users and access', mode: 'dropdown',
    children: [
      { id: 'users', title: 'Users', route: '/users', permission: 'Users.list' },
      { id: 'roles', title: 'Roles', route: '/roles', permission: 'Roles.list' },
    ],
  },
  {
    id: 'system', title: 'System', mode: 'panel', animation: 'stagger',
    children: [
      { id: 'logs', title: 'Logs', route: '/logs', permission: 'Logs.list', group_label: 'Monitoring' },
      { id: 'queue', title: 'Queue', route: '/queue', permission: 'Queue.list', group_label: 'Monitoring' },
      { id: 'media', title: 'Media', route: '/media', permission: 'Media.list', group_label: 'Content' },
    ],
  },
  { id: 'off', title: 'Hidden', route: '/off', visible: false },
]

describe('sidebar menu OR rule', () => {
  it('shows a parent when any child is visible and hides it when none is', () => {
    expect(menuVisible(MENUS[2], ['Roles.list'])).toBe(true)
    expect(menuVisible(MENUS[2], ['Forms.list'])).toBe(false)
  })

  it('trims parents to their visible children and drops inactive menus', () => {
    const shown = visibleMenus(MENUS, ['Forms.list', 'Roles.list'])
    expect(shown.map((m) => m.id)).toEqual(['dash', 'forms', 'access'])
    expect(shown[2].children?.map((c) => c.id)).toEqual(['roles'])
  })

  it('trusts the server scoping when no permission list is given', () => {
    expect(visibleMenus(MENUS).map((m) => m.id)).toEqual(['dash', 'forms', 'access', 'system'])
  })

  it('hides a parent whose children are all inactive', () => {
    expect(menuVisible({ id: 'p', mode: 'dropdown', children: [{ id: 'c', route: '/c', visible: false }] })).toBe(false)
  })
})
