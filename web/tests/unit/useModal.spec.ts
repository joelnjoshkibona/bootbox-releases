import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { ModalHost } from '@/components/app/modal-host'
import { AppDialog } from '@/components/ui/dialog'
import { i18n } from '@/app/i18n'
import { closeAll, modalStack, openModal } from '@/app/composables/useModal'

// A dialog that takes the host's `open` and asks to close through update:open, like every library dialog.
const Dlg = defineComponent({
  props: { open: Boolean, name: { type: String, default: 'one' } },
  emits: ['update:open'],
  setup: (props, { emit }) => () => h(AppDialog, { open: props.open, title: `Dialog ${props.name}`, 'onUpdate:open': (v: boolean) => emit('update:open', v) }, () => h('p', { id: `body-${props.name}` }, props.name)),
})

let host: VueWrapper
beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
  host = mount(ModalHost, { attachTo: document.body, global: { plugins: [i18n] } })
})
afterEach(() => {
  closeAll()
  vi.runAllTimers()
  host.unmount()
  vi.useRealTimers()
  document.body.innerHTML = ''
})

const titles = () => [...document.body.querySelectorAll('[role="dialog"] h2')].map((e) => e.textContent)

describe('useModal / ModalHost', () => {
  it('close() resolves the result promise with the given value and calls onClose once', async () => {
    const onClose = vi.fn()
    const m = openModal(Dlg, {}, { onClose })
    await flushPromises()
    m.close('saved')
    await expect(m.result).resolves.toBe('saved')
    m.close('again')
    expect(onClose).toHaveBeenCalledTimes(1)
    expect(onClose).toHaveBeenCalledWith('saved')
    await flushPromises()
    vi.advanceTimersByTime(300)
    expect(modalStack).toHaveLength(0)
  })

  it('a dismissed modal (the Close in its footer) resolves undefined and leaves the stack', async () => {
    const m = openModal(Dlg)
    await flushPromises()
    document.body.querySelector<HTMLButtonElement>('[data-testid="dialog-close"]')!.click() // the footer's Close: a dialog has no ×
    await expect(m.result).resolves.toBeUndefined()
    vi.advanceTimersByTime(300)
    await flushPromises()
    expect(titles()).toEqual([])
  })
})
