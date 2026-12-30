import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import { i18n } from '@/app/i18n'
import { useAuthStore } from '@/app/stores/auth'
import { RecordLink } from '@/components/app/record-link'

const global = { plugins: [i18n] }
const link = (props: Record<string, unknown>) => mount(RecordLink, { props: { module: 'Locations', ...props }, global })

/** A related record is a link only when it can open: no permission, deleted and missing read as text. */
describe('RecordLink', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    useAuthStore().permissions = ['Locations.view']
  })

  it('without the view permission it is plain text with a lock and the reason', () => {
    useAuthStore().permissions = []
    const w = link({ value: { id: 1, label: 'Arusha Branch' } })
    expect(w.find('a').exists()).toBe(false)
    const s = w.get('[data-link-state="denied"]')
    expect(s.attributes('title')).toBe("You don't have permission to open this.")
    expect(s.text()).toContain('Arusha Branch')
    // a record outside the user's locations (the API marks it restricted) reads the same, with its own reason
    useAuthStore().permissions = ['Locations.view']
    expect(link({ value: { id: 2, label: 'Moshi Branch', restricted: true } }).get('[data-link-state="denied"]').attributes('title')).toBe(i18n.global.t('recordLink.restricted'))
    // a sample module with no permission of its own opts out
    expect(link({ value: { id: 1, label: 'Arusha Branch' }, permission: '' }).find('a').exists()).toBe(true)
  })

  it('a deleted record is struck through with "Deleted"; a missing one says it no longer exists', () => {
    const deleted = link({ value: { id: 1, label: 'Kisutu Branch', deleted: true } })
    expect(deleted.find('a').exists()).toBe(false)
    expect(deleted.get('.line-through').text()).toBe('Kisutu Branch')
    expect(deleted.text()).toContain('Deleted')
    const missing = link({ value: { id: 9, label: '', missing: true } })
    expect(missing.find('a').exists()).toBe(false)
    expect(missing.text()).toBe('No longer exists')
  })
})
