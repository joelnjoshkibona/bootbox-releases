import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { RichText } from '@/components/app/rich-text'
import { i18n } from '@/app/i18n'

const global = { plugins: [i18n] }

// jsdom has no layout: ProseMirror scrolls the selection into view through these.
const noRects = () => Object.assign([], { item: () => null }) as unknown as DOMRectList
const zeroRect = () => ({ x: 0, y: 0, top: 0, left: 0, right: 0, bottom: 0, width: 0, height: 0, toJSON: () => ({}) }) as DOMRect
Range.prototype.getClientRects = noRects
Range.prototype.getBoundingClientRect = zeroRect
Element.prototype.getClientRects = noRects
const tool = (w: ReturnType<typeof mount>, label: string) => w.find(`button[aria-label="${label}"]`)
// Tiptap is its own file, loaded on mount.
const ready = async (w: ReturnType<typeof mount>) => {
  await vi.waitFor(() => expect(w.find('.ProseMirror').exists()).toBe(true))
  await flushPromises()
}

describe('RichText (Tiptap)', () => {
  it('renders the sanitized modelValue and counts characters', async () => {
    const w = mount(RichText, { props: { modelValue: '<p>Hello <strong>world</strong></p><script>x()</script>', max: 5 }, global, attachTo: document.body })
    await ready(w)
    expect(w.find('.ProseMirror').html()).toContain('<strong>world</strong>')
    expect(w.find('.ProseMirror').html()).not.toContain('script')
    expect(w.text()).toContain('11 / 5')
    expect(w.find('p.text-destructive').exists()).toBe(true)
    w.unmount()
  })

  it('emits sanitized HTML when a toolbar command runs', async () => {
    const w = mount(RichText, { props: { modelValue: '<p>Hi</p>' }, global, attachTo: document.body })
    await ready(w)
    ;(w.vm as unknown as { editor: { commands: { selectAll: () => void } } }).editor.commands.selectAll()
    await tool(w, 'Bold').trigger('click')
    await flushPromises()
    expect(w.emitted('update:modelValue')?.at(-1)?.[0]).toBe('<p><strong>Hi</strong></p>')
    w.unmount()
  })

  it('follows an external modelValue change when not focused', async () => {
    const w = mount(RichText, { props: { modelValue: '<p>One</p>' }, global, attachTo: document.body })
    await ready(w)
    await w.setProps({ modelValue: '<h2>Two</h2>' })
    expect(w.find('.ProseMirror').html()).toContain('<h2>Two</h2>')
    w.unmount()
  })
})
