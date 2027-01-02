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

  it('puts a photo in the text as a link, and the link follows the photo', async () => {
    const view = { id: 'a1', words: 'The view' }
    const text = '<p>Before <a href="#photo-a1">Old words</a> after</p>'
    const w = mount(RichText, { props: { modelValue: text, photos: [] as { id: string; words: string }[], addPhoto: async () => ({ id: 'b2', words: 'New one' }) }, global, attachTo: document.body })
    await ready(w)
    const saved = () => w.emitted('update:modelValue')?.at(-1)?.[0]
    expect(saved()).toBeUndefined() // the photos may arrive after the text: nothing is taken out

    await w.setProps({ photos: [view] })
    expect(saved()).toBe('<p>Before <a href="#photo-a1">The view</a> after</p>')

    ;(w.vm as unknown as { editor: { commands: { setTextSelection: (at: number) => void } } }).editor.commands.setTextSelection(1)
    await tool(w, 'Photo in the text').trigger('click')
    await w.findAll('button').find((b) => b.text() === 'Add a photo')!.trigger('click')
    await flushPromises()
    expect(saved()).toBe('<p><a href="#photo-b2">New one</a> Before <a href="#photo-a1">The view</a> after</p>')

    await w.setProps({ photos: [{ id: 'b2', words: 'New one' }] })
    expect(saved()).toBe('<p><a href="#photo-b2">New one</a> Before  after</p>')
    w.unmount()
  })

  it('keeps the links when the photos are given after the editor has loaded, and counts their words', async () => {
    const text = '<p>See <a href="#photo-a1">The view</a> here</p>'
    const w = mount(RichText, { props: { modelValue: text, max: 50, photos: undefined as { id: string; words: string }[] | undefined }, global, attachTo: document.body })
    await ready(w)
    await w.setProps({ photos: [{ id: 'a1', words: 'The view' }] })
    expect(w.emitted('update:modelValue')).toBeUndefined() // shown again, not changed
    expect(w.text()).toContain('17 / 50')

    ;(w.vm as unknown as { editor: { commands: { setTextSelection: (at: number) => void } } }).editor.commands.setTextSelection(1)
    await tool(w, 'Photo in the text').trigger('click')
    await tool(w, 'Put in the text: The view').trigger('click')
    expect(w.emitted('update:modelValue')?.at(-1)?.[0]).toBe('<p><a href="#photo-a1">The view</a> See  here</p>') // in a text once: put in again, it moves
    w.unmount()
  })

  it('has no photo button and keeps no photo link unless it is given photos', async () => {
    const w = mount(RichText, { props: { modelValue: '<p><a href="#photo-a1">x</a></p>' }, global, attachTo: document.body })
    await ready(w)
    expect(tool(w, 'Photo in the text').exists()).toBe(false)
    expect(w.find('.ProseMirror').html()).not.toContain('#photo-')
    w.unmount()
  })
})
