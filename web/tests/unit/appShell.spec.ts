import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { AppShell } from '@/components/app/shell'
import { NAV, resetNav, type MenuNode } from '@/components/app/sidebar'
import { i18n } from '@/app/i18n'

const menus: MenuNode[] = [
  { id: 'forms', title: 'Forms', icon: 'ClipboardList', route: '/forms', count: 8 },
  { id: 'access', title: 'Users and access', icon: 'ShieldCheck', mode: 'dropdown', children: [{ id: 'roles', title: 'Roles', icon: 'Shield', route: '/roles', permission: 'Roles.list' }, { id: 'new-role', title: 'New role', icon: 'Plus', route: '/roles/new', permission: 'Roles.list' }] },
  { id: 'secret', title: 'Secret', icon: 'Lock', mode: 'dropdown', children: [{ id: 'x', title: 'X', route: '/x', permission: 'X.list' }] },
]
const org = { id: 'k', name: 'Kilima Retail', slug: 'kilima-retail', role: 'owner', accent: 'teal', formCount: 8 }

afterEach(() => resetNav())

describe('AppShell + SideNav', () => {
  it('renders the database menu with the OR rule, opens the dropdown of the page navigated to and emits navigation', async () => {
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }) })
    const warn = vi.spyOn(console, 'warn')
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] })
    await router.push('/forms')
    const w = mount(AppShell, { props: { menus, permissions: ['Roles.list'], org, orgs: [org], title: 'Roles', userInitials: 'AJ' }, slots: { default: '<p id="page">Page</p>' }, global: { plugins: [router, i18n] }, attachTo: document.body })
    await flushPromises()
    const text = w.text()
    expect(text).toContain('Users and access')
    expect(text).not.toContain('Secret')
    expect(NAV.open).toBe(null) // a page outside every dropdown opens none
    await router.push('/roles/4')
    await flushPromises()
    expect(NAV.open).toBe('access') // navigating opens the dropdown that holds the page
    const marked = () => w.findAll('[aria-current=page]').map((b) => b.text())
    expect(marked()).toContain('Roles')
    await router.push('/roles/new')
    await flushPromises()
    expect(marked()).toContain('New role') // its own entry, and not the list it is under as well
    expect(marked()).not.toContain('Roles')
    expect(w.find('#page').exists()).toBe(true)
    await w.findAll('button').find((b) => b.text().startsWith('Forms'))!.trigger('click')
    expect(w.emitted('navigate')?.[0]).toEqual(['/forms'])
    expect(warn).not.toHaveBeenCalled()
    w.unmount()
  })
})
