import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { i18n } from '@/app/i18n'
import { createSelectLabels, provideSelectLabels, type SelectId } from '@/app/composables/useSelectLabels'
import { ApiSelect, apiSelectDefaults } from '@/components/app/api-select'

// A product that opens every picker as a dialog: choosing several users is one change, made by Save and by nothing else.
const USERS = [{ value: 1, label: 'Amina' }, { value: 2, label: 'Omari' }, { value: 3, label: 'Rehema' }]

async function picker(value: SelectId | SelectId[], multiple: boolean) {
  apiSelectDefaults.presentation = 'dialog'
  const model = ref(value)
  const changed = vi.fn((v: SelectId | SelectId[]) => (model.value = v))
  const store = createSelectLabels({ fetcher: async (_m, q) => ({ data: USERS.filter((p) => !(q.exclude ?? []).map(String).includes(String(p.value))), selected: USERS.filter((p) => (q.ids ?? []).map(String).includes(String(p.value))), meta: { has_more: false } }) })
  const Host = defineComponent({ setup: () => (provideSelectLabels(store), () => h(ApiSelect, { module: 'users', label: 'Users', multiple, modelValue: model.value, 'onUpdate:modelValue': changed })) })
  const w = mount(Host, { attachTo: document.body, global: { plugins: [i18n] } })
  const open = async () => {
    await w.get('[role=combobox]').trigger('click')
    await flushPromises()
  }
  await open()
  return { w, changed, open }
}
const dialog = () => document.querySelector('[data-testid=api-select-dialog]')
const click = async (el: Element | null | undefined) => {
  ;(el as HTMLElement).click()
  await flushPromises()
}
const option = (name: string) => [...document.querySelectorAll('[role=option]')].find((o) => o.textContent?.includes(name))
const button = (id: string) => document.querySelector(`[data-testid=api-select-${id}]`)

afterEach(() => {
  apiSelectDefaults.presentation = 'popover'
  document.body.innerHTML = ''
})

describe('ApiSelect as a dialog', () => {
  it('several: one change on Save, none when closed, and Clear waits for Save', async () => {
    const { w, changed, open } = await picker(['1'], true) // the page holds the id as text, the list as a number
    expect(option('Amina')!.getAttribute('aria-selected')).toBe('true')
    await click(option('Omari'))
    await click(option('Rehema'))
    await click(option('Amina'))
    expect(changed).not.toHaveBeenCalled()
    await click(dialog()!.querySelector('button[aria-label=Close]'))
    expect([dialog(), changed.mock.calls.length]).toEqual([null, 0])

    await open()
    await click(option('Omari'))
    await click(button('save'))
    expect([changed.mock.calls, dialog()]).toEqual([[[['1', 2]]], null])

    // Show selected lists the choices alone; one unticked there stays, to tick again, and Show all brings the rest back
    await open()
    await click(button('only'))
    expect(document.querySelectorAll('[role=option]').length).toBe(2)
    await click(option('Omari'))
    expect([document.querySelectorAll('[role=option]').length, dialog()!.textContent]).toEqual([2, expect.stringContaining('1 selected')])
    await click(option('Omari'))
    await click(button('only'))
    expect(document.querySelectorAll('[role=option]').length).toBe(3)
    expect(changed).toHaveBeenCalledTimes(1)
    await click(dialog()!.querySelector('button[aria-label=Close]'))

    await open()
    await click(button('clear'))
    expect(changed).toHaveBeenCalledTimes(1)
    await click(button('save'))
    expect(changed.mock.calls[1]).toEqual([[]])
    w.unmount()
  })

  it('one: saved on the click, emptied by Clear, and there is no Save', async () => {
    const { w, changed, open } = await picker('', false)
    expect(button('save')).toBeNull()
    await click(option('Omari'))
    expect([changed.mock.calls, dialog()]).toEqual([[[2]], null])
    await open()
    await click(button('clear'))
    expect([changed.mock.calls[1], dialog()]).toEqual([[''], null])
    w.unmount()
  })
})
