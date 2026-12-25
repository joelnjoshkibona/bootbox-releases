/* eslint-disable vue/one-component-per-file -- small test pages and hosts */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h, ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/app/i18n'
import { closeAll } from '@/app/composables/useModal'
import { registerRecordModules } from '@/app/recordModules'
import { useAuthStore } from '@/app/stores/auth'
import type { ModuleDefinition } from '@/app/modules'
import { useLeaveGuard } from '@/app/composables/useLeaveGuard'
import { closedBy, closeRecordDialog, closeRecordDialogsAbove, openRecordTab, parseOpen, recordDialogs, serializeOpen, syncRecordDialogs } from '@/components/app/record-dialog'
import { CoreModulePage } from '@/components/app/module-page'
import { LeaveGuardDialog } from '@/components/app/save-bar'
import { ModalHost } from '@/components/app/modal-host'

/** The record dialog (with tabs) and related links (a related link opens the record's details page in a dialog). */

const Page = defineComponent({
  props: { embedId: String, embedTab: String },
  emits: ['update:embedTab', 'tabs', 'meta'],
  setup(p, { emit }) {
    emit('tabs', [
      { key: 'overview', label: 'Overview' },
      { key: 'users', label: 'Users', count: 3 },
      { key: 'history', label: 'History' },
    ])
    emit('meta', { title: `Place ${p.embedId}` })
    return () => h('p', { 'data-page': p.embedId }, `tab:${p.embedTab}`)
  },
})
/** A details page with staged edits and a header action, as a role's page has. */
const dirty = ref(false)
let mounts = 0
const EditingPage = defineComponent({
  props: { embedId: String, embedTab: String },
  emits: ['update:embedTab', 'update:embedId', 'tabs', 'meta'],
  setup(p, { emit }) {
    mounts++
    const guard = useLeaveGuard(dirty, { save: async () => void (dirty.value = false), discard: () => (dirty.value = false) })
    emit('meta', { title: `Role ${p.embedId}` })
    return () => [
      h(CoreModulePage, { bare: true, tabs: [{ key: 'overview', label: 'Overview' }], activeTab: 'overview' }, {
        actions: () => h('button', { 'data-testid': 'page-edit', onClick: () => emit('update:embedId', 'R2') }, 'Edit'),
        default: () => h('p', { 'data-editing': p.embedId }, `id:${p.embedId}`),
      }),
      h(LeaveGuardDialog, { guard }),
    ]
  },
})
const MODS: ModuleDefinition[] = [
  {
    key: 'Places',
    path: 'places',
    label: 'locations.curtain.show',
    tabs: [
      { key: 'overview', label: 'locations.tabs.overview' },
      { key: 'users', label: 'locations.tabs.users' },
      { key: 'costs', label: 'locations.tabs.details', permission: 'Places.costs' },
      { key: 'history', label: 'locations.tabs.history' },
    ],
    page: Page,
  },
  { key: 'Notes' },
  { key: 'Grants', path: 'grants', label: 'locations.curtain.show', tabs: [{ key: 'overview', label: 'locations.tabs.overview' }], page: EditingPage },
]

const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:org/:rest(.*)*', component: { render: () => null } }] })
function mountHost() {
  return mount(ModalHost, { attachTo: document.body, global: { plugins: [i18n, router] } })
}

beforeEach(async () => {
  setActivePinia(createPinia())
  registerRecordModules(MODS)
  await router.push('/kilima/home')
})
afterEach(async () => {
  closeAll()
  await new Promise((r) => setTimeout(r, 250))
  document.body.innerHTML = ''
})

describe('the record dialog link', () => {
  it('writes and reads ?open=, bottom first', () => {
    const list = [
      { module: 'Places', id: 'ARU-01', tab: 'users' },
      { module: 'Places', id: 'NTH', tab: 'overview' },
    ]
    expect(serializeOpen(list)).toBe('places/ARU-01/users,places/NTH/overview')
    expect(parseOpen('places/ARU-01/users,places/NTH,nowhere/x/y')).toEqual([
      { module: 'Places', id: 'ARU-01', tab: 'users' },
      { module: 'Places', id: 'NTH', tab: undefined },
    ])
  })

  it('a module without a page opens no dialog', () => {
    expect(openRecordTab('Notes', 1)).toBeNull()
    expect(openRecordTab('Nobody', 1)).toBeNull()
    expect(recordDialogs).toHaveLength(0)
  })

  it('a link makes the dialogs match: keeps the matching ones, closes the rest, opens the missing', async () => {
    const w = mountHost()
    syncRecordDialogs('places/A/overview,places/B/users')
    const first = recordDialogs[0]
    syncRecordDialogs('places/A/history,places/C/overview')
    expect(recordDialogs.map((e) => [e.id, e.tab])).toEqual([
      ['A', 'history'],
      ['C', 'overview'],
    ])
    expect(recordDialogs[0]).toBe(first)
    syncRecordDialogs('')
    expect(recordDialogs).toHaveLength(0)
    w.unmount()
  })

  it('a tab the user may not see opens the first tab instead', async () => {
    const w = mountHost()
    openRecordTab('Places', 'A', 'costs')
    await flushPromises()
    expect(recordDialogs[0].tab).toBe('overview')
    w.unmount()
  })
})

describe('editing inside a record dialog', () => {
  const buttons = () => [...document.body.querySelectorAll<HTMLButtonElement>('button')]
  const button = (text: string) => buttons().find((b) => b.textContent?.trim() === text)

  it('closing with staged edits asks first: Stay keeps the dialog, Discard and close closes it', async () => {
    const w = mountHost()
    openRecordTab('Grants', 'R1')
    await flushPromises()
    dirty.value = true
    closeRecordDialog(recordDialogs[0])
    await flushPromises()
    expect(recordDialogs).toHaveLength(1)
    expect(document.body.textContent).toContain('Close without saving?')
    button('Stay')!.click()
    await flushPromises()
    expect(recordDialogs).toHaveLength(1)
    // Esc asks the same question
    document.body.querySelector('[data-testid=app-dialog]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(recordDialogs).toHaveLength(1)
    button('Discard and close')!.click()
    await flushPromises()
    expect(dirty.value).toBe(false)
    expect(recordDialogs).toHaveLength(0)
    w.unmount()
  })

  it('Save and close saves, then closes; a trail step asks for the dialog it closes', async () => {
    const w = mountHost()
    openRecordTab('Places', 'A')
    openRecordTab('Grants', 'R1')
    await flushPromises()
    dirty.value = true
    closeRecordDialogsAbove(0)
    await flushPromises()
    expect(recordDialogs).toHaveLength(2)
    button('Save and close')!.click()
    await flushPromises()
    expect(dirty.value).toBe(false)
    expect(recordDialogs.map((e) => e.id)).toEqual(['A'])
    w.unmount()
  })

  it('a record saved to a new address moves the dialog there without drawing the page again', async () => {
    const w = mountHost()
    dirty.value = false
    openRecordTab('Grants', 'R1')
    await flushPromises()
    const before = mounts
    document.body.querySelector<HTMLButtonElement>('[data-testid=page-edit]')!.click()
    await flushPromises()
    expect(recordDialogs[0].id).toBe('R2')
    expect(document.body.querySelector('[data-editing]')?.textContent).toBe('id:R2')
    expect(mounts).toBe(before)
    w.unmount()
  })

  it('knows which dialogs a navigation closes: Back, Forward, Open full page', () => {
    syncRecordDialogs('places/A/overview,grants/R1/overview')
    const [a, r] = recordDialogs
    const on = { path: '/kilima/home' }
    expect(closedBy({ path: '/kilima/home', query: { open: 'places/A/users' } }, on)).toEqual([r])
    expect(closedBy({ path: '/kilima/home', query: { open: 'places/A/overview,grants/R1/history' } }, on)).toEqual([])
    expect(closedBy({ path: '/kilima/roles/R1', query: {} }, on)).toEqual([r, a])
  })
})

describe('a user who may not see the module', () => {
  it('opens no dialog for its records, real or invented, and a link keeps only what they may open', () => {
    const auth = useAuthStore()
    auth.permissions = ['Places.view']
    auth.profileLoaded = true

    expect(openRecordTab('Grants', 'R1')).toBeNull()
    expect(openRecordTab('Grants', 'no-such-role')).toBeNull()
    expect(recordDialogs).toHaveLength(0)

    syncRecordDialogs('places/ARU-01/users,grants/R1/overview')
    expect(serializeOpen()).toBe('places/ARU-01/users')
  })
})
