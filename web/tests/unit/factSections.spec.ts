import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { FactSections, shownSections, type FactSection } from '@/components/app/facts'
import { i18n } from '@/app/i18n'

const global = { plugins: [i18n], stubs: { RecordLink: { props: ['value'], template: '<a>{{ value.label }}</a>' }, MediaValue: true } }

/** an Overview of full-width section cards; fields on a quarter grid, label on top; empty optional ones left out. */
describe('FactSections', () => {
  const sections: FactSection[] = [
    { key: 'details', title: 'Details', facts: [
      { icon: 'Type', label: 'Name', value: 'Rice 5kg', required: true },
      { icon: 'Hash', label: 'External ref', value: '' },
      { icon: 'Tag', label: 'Tracking', value: null },
    ] },
    { key: 'amounts', title: 'Amounts', facts: [{ icon: 'Banknote', label: 'Cost price', value: '2,500', num: true }] },
    { key: 'links', title: 'Links', facts: [
      { icon: 'Layers', label: 'Category', link: { module: 'ItemCategories', value: { id: 3, label: 'Groceries' } } },
      { icon: 'Ruler', label: 'Unit', link: null },
    ] },
    { key: 'notes', title: 'Notes', facts: [{ icon: 'AlignLeft', label: 'Notes', value: '', long: true }] },
    { key: 'must', title: 'Must', facts: [{ icon: 'Hash', label: 'Code', value: '', required: true }] },
  ]

  it('leaves out empty optional fields and empty sections; a required empty one shows "–"', () => {
    expect(shownSections(sections).map((s) => [s.key, s.facts.map((f) => f.label)])).toEqual([
      ['details', ['Name']],
      ['amounts', ['Cost price']],
      ['links', ['Category']],
      ['must', ['Code']],
    ])
    // four fields in all: one card (the design review)
    const w = mount(FactSections, { props: { sections }, global })
    expect(w.findAll('h3').map((h) => h.text())).toEqual(['Details'])
    expect(w.text()).not.toContain('External ref')
    expect(w.text()).toContain('Groceries')
    expect(w.findAll('[data-testid="overview-details"] dd').at(-1)!.text()).toBe('–')
  })
})
