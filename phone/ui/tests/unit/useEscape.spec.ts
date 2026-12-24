import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, h, nextTick, ref } from 'vue'
import { useEscape } from '@/app/lib/useEscape'

/* Back (Escape) closes the top layer only: the file viewer over a form closes, the form stays. */
const Layer = defineComponent({
  props: { open: { type: Boolean, required: true }, onClose: { type: Function, required: true } },
  setup(props) {
    useEscape(() => props.open, () => (props.onClose as () => void)())
    return () => h('div')
  },
})
const escape = () => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))

describe('useEscape', () => {
  it('closes the newest open layer only, then the one under it', async () => {
    const form = ref(true)
    const viewer = ref(false)
    const closeForm = vi.fn(() => (form.value = false))
    const closeViewer = vi.fn(() => (viewer.value = false))
    const w = mount(defineComponent({ setup: () => () => [h(Layer, { open: form.value, onClose: closeForm }), h(Layer, { open: viewer.value, onClose: closeViewer })] }))
    viewer.value = true
    await nextTick()
    escape()
    await nextTick()
    expect(closeViewer).toHaveBeenCalledTimes(1)
    expect(closeForm).not.toHaveBeenCalled()
    escape()
    await nextTick()
    expect(closeForm).toHaveBeenCalledTimes(1)
    escape() // nothing open: nothing happens
    expect(closeForm).toHaveBeenCalledTimes(1)
    w.unmount()
  })
})
