/* eslint-disable vue/one-component-per-file -- small test pages */
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/app/i18n'
import type { ExtraTabDefinition, ModuleDefinition, RecordTabOf } from '@/app/modules'
import { extraTabsOf, recordModule, registerRecordModules, withExtraTabs } from '@/app/recordModules'
import { useAuthStore } from '@/app/stores/auth'
import { CoreModulePage, useExtraTabs, visibleExtraTabs, type DetailsTab } from '@/components/app/module-page'

/** A module adds a tab to another module's details page (ModuleDefinition.extraTabs). */

declare module '@/app/modules' {
  interface RecordTabMap {
    TestPlaces: 'overview' | 'users' | 'history'
  }
  interface RecordExtraTabMap {
    'TestPlaces.notes': true
    'TestPlaces.costs': true
  }
}

const Page = defineComponent({ setup: () => () => h('p', 'page') })
const NotesTab = defineComponent({ props: { recordId: String, record: Object }, setup: (p) => () => h('p', { 'data-notes': p.recordId }, `notes of ${(p.record as { name?: string } | undefined)?.name}`) })
const host: ModuleDefinition = {
  key: 'TestPlaces',
  path: 'test-places',
  tabs: [
    { key: 'overview', label: 'locations.tabs.overview' },
    { key: 'users', label: 'locations.tabs.users' },
    { key: 'history', label: 'locations.tabs.history' },
  ],
  page: Page,
}
const notes: ModuleDefinition = {
  key: 'TestNotes',
  extraTabs: [
    { on: 'TestPlaces.costs', label: 'locations.tabs.details', permission: 'TestNotes.costs', order: 20, component: NotesTab },
    { on: 'TestPlaces.notes', label: 'locations.tabs.details', permission: 'TestNotes.list', order: 10, component: NotesTab },
  ],
}

const own: DetailsTab[] = [
  { key: 'overview', label: 'Overview' },
  { key: 'users', label: 'Users' },
  { key: 'history', label: 'History' },
]

beforeEach(() => {
  setActivePinia(createPinia())
  registerRecordModules([host, notes])
})

describe('extra tabs on another module\'s details page', () => {
  it('sit after the page\'s own tabs and before History, ordered', () => {
    expect(extraTabsOf('TestPlaces').map((x) => [x.key, x.from])).toEqual([
      ['notes', 'TestNotes'],
      ['costs', 'TestNotes'],
    ])
    expect(withExtraTabs(own, [{ key: 'notes', label: 'Notes' }]).map((x) => x.key)).toEqual(['overview', 'users', 'notes', 'history'])
    expect(withExtraTabs([{ key: 'overview', label: 'O' }], [{ key: 'notes', label: 'N' }]).map((x) => x.key)).toEqual(['overview', 'notes'])
  })

  it('join the record dialog\'s tab list, so a link may open them', () => {
    expect(recordModule('TestPlaces')!.tabs.map((x) => x.key)).toEqual(['overview', 'users', 'notes', 'costs', 'history'])
  })

  it('are hidden without their permission', () => {
    expect(visibleExtraTabs('TestPlaces', (p) => p === 'TestNotes.list').map((x) => x.key)).toEqual(['notes'])
    expect(visibleExtraTabs('TestPlaces', () => false)).toEqual([])
    expect(visibleExtraTabs(undefined, () => true)).toEqual([])
  })

  it('fail loudly on a page that does not exist or a key the page already has', () => {
    const bad = (x: Partial<ExtraTabDefinition>) => () => registerRecordModules([host, { key: 'Bad', extraTabs: [{ on: 'TestPlaces.notes', label: 'l', component: NotesTab, ...x } as ExtraTabDefinition] }])
    expect(bad({ on: 'Nowhere.notes' as never })).toThrow(/has no details page/)
    expect(bad({ on: 'TestPlaces.users' as never })).toThrow(/already on TestPlaces/)
    expect(bad({ on: 'TestPlaces' as never })).toThrow(/must be '<Module>.<tab>'/)
    expect(() => registerRecordModules([host, notes, { key: 'Twice', extraTabs: [{ on: 'TestPlaces.notes', label: 'l', component: NotesTab }] }])).toThrow(/already on TestPlaces/)
  })

  it('are typed: a wrong page or tab fails the type check', () => {
    const ok: RecordTabOf<'TestPlaces'>[] = ['overview', 'notes', 'costs', 'history']
    // @ts-expect-error not a tab of TestPlaces, neither its own nor added
    const wrong: RecordTabOf<'TestPlaces'> = 'transfers'
    // @ts-expect-error only declared '<Module>.<tab>' names may be used
    const def: ExtraTabDefinition = { on: 'TestPlaces.transfers', label: 'l', component: NotesTab }
    // the type check is the test (the two lines above must stay errors); at run time the added tab is one of the page's
    void wrong
    void def
    expect(ok).toContain('notes')
  })

  it.each([
    ['named by the page', { uuid: 'aru', record: { name: 'Arusha Branch' } }],
    ['only on the record (Users, Roles)', { record: { uuid: 'aru', name: 'Arusha Branch' } }],
  ])('are drawn by CoreModulePage with the record id and the record: the id %s', async (_where, shown) => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: Page }] })
    await router.push('/')
    useAuthStore().permissions = ['TestNotes.list']
    const Host = defineComponent({
      setup() {
        const tabs = useExtraTabs('TestPlaces', own)
        return () => h(CoreModulePage, { tabs: tabs.value, activeTab: 'notes', recordModule: 'TestPlaces', ...shown, title: 'Arusha Branch' }, { default: ({ tab }: { tab: string }) => h('p', { 'data-own': tab }, tab) })
      },
    })
    const w = mount(Host, { global: { plugins: [i18n, router] } })
    await flushPromises()
    expect(w.find('[data-notes="aru"]').text()).toBe('notes of Arusha Branch')
    expect(w.text()).not.toContain('Costs')
    expect(w.findAll('[role="tab"]').map((x) => x.text())).toEqual(['Overview', 'Users', 'Details', 'History'])
    w.unmount()
  })
})
