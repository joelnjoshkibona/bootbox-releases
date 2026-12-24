import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { MenuVisibilityTree } from '@/components/app/menu-visibility-tree'
import { AccessGate } from '@/components/app/module-page'
import { PermissionMatrix, type PermissionItem } from '@/components/app/permission-matrix'
import type { MenuNode } from '@/components/app/sidebar'
import { Checkbox } from '@/components/ui/checkbox'
import { i18n } from '@/app/i18n'
import { apiContext } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { useMenusStore } from '@/app/stores/menus'
import { useOrgStore } from '@/app/stores/org'

const perms: PermissionItem[] = [
  { name: 'Roles.list', label: 'View roles', menu: { label: 'Roles', icon: 'Shield' } },
  { name: 'Roles.edit', label: 'Edit roles' },
  { name: 'Users.list', label: 'View users' },
]

describe('PermissionMatrix', () => {
  const global = { plugins: [i18n] }

  it('ticks a permission, a whole module, and counts applied', async () => {
    const w = mount(PermissionMatrix, { props: { modelValue: ['Roles.list'], permissions: perms }, global })
    expect(w.text()).toContain('1 applied · 2 not')
    expect(w.text()).toContain('Shows Roles')
    const boxes = w.findAllComponents(Checkbox)
    expect(boxes[0].props('indeterminate')).toBe(true) // Roles module: some
    await boxes[1].trigger('click') // Roles.list row off
    expect(w.emitted('update:modelValue')?.[0][0]).toEqual([])
    await boxes[0].trigger('click') // module: some → all
    expect(w.emitted('update:modelValue')?.[1][0]).toEqual(['Roles.list', 'Roles.edit'])
  })

  it('readonly disables every checkbox and shows the reason', async () => {
    const w = mount(PermissionMatrix, { props: { modelValue: [], permissions: perms, readonly: true, readonlyReason: 'Owner has all.' }, global })
    expect(w.text()).toContain('Owner has all.')
    expect(w.findAllComponents(Checkbox).every((c) => c.attributes('disabled') !== undefined)).toBe(true)
    await w.findAllComponents(Checkbox)[1].trigger('click')
    expect(w.emitted('update:modelValue')).toBeUndefined()
  })
})

describe('MenuVisibilityTree', () => {
  const global = { plugins: [i18n] }
  const menus: MenuNode[] = [
    { id: 'forms', title: 'Forms', icon: 'ClipboardList', route: '/forms', permission: 'Forms.list' },
    { id: 'access', title: 'Access', mode: 'dropdown', children: [{ id: 'u', title: 'Users', route: '/users', permission: 'Users.list' }, { id: 'r', title: 'Roles', route: '/roles', permission: 'Roles.list' }] },
  ]

  it('applies the OR rule to the Visible / Hidden pill and toggles leaves', async () => {
    const w = mount(MenuVisibilityTree, { props: { menus, modelValue: ['Users.list'] }, global })
    expect(w.text()).toContain('Hidden') // Forms
    expect(w.findAll('li > div')[1].text()).toContain('Visible') // Access: one child is enough
    const boxes = w.findAllComponents(Checkbox)
    expect(boxes[1].props('indeterminate')).toBe(true)
    await w.get('[aria-label="Toggle Forms"]').trigger('click')
    expect(w.emitted('update:modelValue')?.[0][0]).toEqual(['Users.list', 'Forms.list'])
  })

  it('a parent toggles every child; ticking all clears them', async () => {
    const w = mount(MenuVisibilityTree, { props: { menus, modelValue: ['Users.list'] }, global })
    await w.get('[aria-label="Toggle Access"]').trigger('click')
    expect(w.emitted('update:modelValue')?.[0][0]).toEqual(['Users.list', 'Roles.list'])
    const all = mount(MenuVisibilityTree, { props: { menus, modelValue: ['Users.list', 'Roles.list'] }, global })
    await all.get('[aria-label="Toggle Access"]').trigger('click')
    expect(all.emitted('update:modelValue')?.[0][0]).toEqual([])
  })

  it('readonly ignores clicks', async () => {
    const w = mount(MenuVisibilityTree, { props: { menus, modelValue: [], readonly: true }, global })
    await w.get('[aria-label="Toggle Forms"]').trigger('click')
    expect(w.emitted('update:modelValue')).toBeUndefined()
  })
})

describe('AccessGate', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    apiContext.organization = 'kilima'
  })

  async function gate(permissions: string[], path: string) {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:org/:section', component: { template: '<i />' } }] })
    await router.push(path)
    useAuthStore().permissions = permissions
    useOrgStore().slug = 'kilima'
    useMenusStore().tree = [{ id: 'r', title: 'Roles', route: 'roles', permission: 'Roles.list', permission_title: 'View roles', visible: permissions.includes('Roles.list') }]
    return mount(AccessGate, { global: { plugins: [i18n, router] }, slots: { default: '<p class="page">The page</p>' } })
  }

  it('renders the page when the leaf permission is held', async () => {
    const w = await gate(['Roles.list'], '/kilima/roles')
    expect(w.find('.page').exists()).toBe(true)
  })

  it('shows No access with Request access when it is not held', async () => {
    const w = await gate([], '/kilima/roles')
    expect(w.find('.page').exists()).toBe(false)
    expect(w.text()).toContain('Roles.list')
    expect(w.text().toLowerCase()).toContain('request access')
  })

  it('shows not found for a segment that is no menu leaf', async () => {
    const w = await gate(['Roles.list'], '/kilima/nothing')
    expect(w.find('.page').exists()).toBe(false)
    expect(w.text()).toContain('404')
  })

  it('takes an explicit segment', async () => {
    const w = await gate(['Roles.list'], '/kilima/other')
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<i />' } }] })
    await router.push('/kilima/other')
    const gated = mount(AccessGate, { props: { segment: 'roles' }, global: { plugins: [i18n, router] }, slots: { default: '<p class="page">ok</p>' } })
    await flushPromises()
    expect(gated.find('.page').exists()).toBe(true)
    w.unmount()
    vi.restoreAllMocks()
  })
})

describe('moduleAccess', () => {
  it('opens a tab-only module\'s page by its address, gated by its list permission', async () => {
    const { moduleAccess } = await import('@/components/app/module-page/useMenuAccess')
    const mods = [{ key: 'TaskNotes', path: 'task-notes', label: 'taskNotes.record' }] as never
    const title = () => 'Task note'
    expect(moduleAccess('task-notes', () => true, title, mods)).toMatchObject({ kind: 'ok', found: { leaf: { permission: 'TaskNotes.list', title: 'Task note' } } })
    expect(moduleAccess('task-notes', () => false, title, mods).kind).toBe('denied')
    expect(moduleAccess('nothing-here', () => true, title, mods).kind).toBe('unknown')
  })
})
