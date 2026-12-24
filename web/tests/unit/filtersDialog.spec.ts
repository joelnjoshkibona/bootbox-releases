import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { computed, ref } from 'vue'
import { FiltersDialog, type ActiveFilter, type FilterField, type Filters, type ListController } from '@/components/app/list-toolbar'
import { i18n } from '@/app/i18n'

// Filters dialog (prototype FiltersDialog): Simple / Advanced, chip selects, Any / Yes / No, an API select with
// "Include locations under them", Clear all / Apply (AppDialog's Close).
const FIELDS: FilterField[] = [
  { key: 'name', label: 'Name', type: 'text' },
  { key: 'level', label: 'Priority', type: 'select', options: [{ value: 'ok', label: 'Normal' }, { value: 'low', label: 'Low' }] },
  { key: 'tracked', label: 'Featured', type: 'boolean' },
  { key: 'price', label: 'Budget (TZS)', type: 'number' },
  { key: 'where', label: 'Location', type: 'select_paginated', module: 'locations' },
]

function controller() {
  const filters = ref<Filters>({})
  const list = {
    noun: 'products',
    fields: ref(FIELDS),
    sorts: ref([]),
    filters,
    sort: ref(''),
    order: ref('asc'),
    search: ref(''),
    loading: ref(false),
    updatedAt: ref(0),
    activeCount: computed(() => Object.keys(filters.value).length),
    refresh: vi.fn(),
    setSort: vi.fn(),
    setFilter: vi.fn(),
    applyFilters: vi.fn((f: Filters) => (filters.value = f)),
    clearAll: vi.fn(() => (filters.value = {})),
    clearSearch: vi.fn(),
  } as unknown as ListController & { applyFilters: ReturnType<typeof vi.fn>; clearAll: ReturnType<typeof vi.fn> }
  return list
}

const body = () => document.body
const button = (text: string) => [...body().querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.trim() === text)!
const open = async (list: ListController) => {
  const w = mount(FiltersDialog, { props: { list, open: true }, attachTo: document.body, global: { plugins: [i18n], stubs: { ApiSelect: { template: '<div data-testid="api-select" />' } } } })
  await flushPromises()
  return w
}
afterEach(() => (document.body.innerHTML = ''))

describe('FiltersDialog', () => {
  it('chips toggle, Any / Yes / No picks one, and Apply sends only what was set', async () => {
    const list = controller()
    const w = await open(list)
    button('Low').click()
    await flushPromises()
    expect(button('Low').getAttribute('aria-pressed')).toBe('true')
    const radios = [...body().querySelectorAll<HTMLElement>('[role=radiogroup] [role=radio]')]
    expect(radios.map((r) => r.textContent?.trim())).toEqual(['Any', 'Yes', 'No'])
    expect(radios[0].getAttribute('aria-checked')).toBe('true')
    radios[1].click()
    await flushPromises()
    expect([...body().querySelectorAll<HTMLElement>('[role=radiogroup] [role=radio]')][1].getAttribute('aria-checked')).toBe('true')
    button('Apply filters').click()
    await flushPromises()
    const sent = list.applyFilters.mock.calls[0][0] as Record<string, ActiveFilter>
    expect(Object.keys(sent).sort()).toEqual(['level', 'tracked'])
    expect(sent.level).toEqual({ operator: 'in', value: ['low'] })
    expect(sent.tracked.value).toBe('yes')
    expect(w.emitted('update:open')).toEqual([[false]])
    w.unmount()
  })

  it('Clear all clears the list and closes; Close closes without applying', async () => {
    const list = controller()
    const w = await open(list)
    document.querySelector<HTMLButtonElement>('[data-testid="dialog-close"]')!.click()
    await flushPromises()
    expect(list.applyFilters).not.toHaveBeenCalled()
    expect(w.emitted('update:open')).toEqual([[false]])
    button('Clear all').click()
    await flushPromises()
    expect(list.clearAll).toHaveBeenCalledOnce()
    w.unmount()
  })
})
