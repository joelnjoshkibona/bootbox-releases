import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

/* The kit's phone pieces: the leaving page pinned at its own box, Undo on a toast and the drawer's
   link numbers, a failed message in red. */
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string) => k, locale: { value: 'en' } }) }))

import ToastCard from '@/components/app/toast/ToastCard.vue'
import MessageBubble from '@/components/ui/MessageBubble.vue'
import Composer from '@/components/ui/Composer.vue'
import { tryOpen } from '@/app/lib/hiddenSpace'

describe('Undo on a toast', () => {
  it('shows Undo and a draining bar, and runs undo on a press', async () => {
    const undo = vi.fn()
    const w = mount(ToastCard, { props: { title: 'Archived', undo, undoFor: 5000 } })
    expect(w.find('.toast-undo-bar').attributes('style')).toContain('5000ms')
    await w.find('[data-testid="toast-undo"]').trigger('click')
    expect(undo).toHaveBeenCalledOnce()
  })
})

describe('MessageBubble and Composer: the pieces a product adds', () => {
  it('the bubble shows its slot in place of the plain words', () => {
    const w = mount(MessageBubble, { props: { dir: 'in', body: 'plain' }, slots: { default: '<a class="marked">0712</a>' } })
    expect(w.find('.marked').exists()).toBe(true)
    expect(w.text()).not.toContain('plain')
  })

  it('a long press on Send holds instead of sending; a tap sends', async () => {
    vi.useFakeTimers()
    const w = mount(Composer, { props: { modelValue: 'later', holdable: true } })
    const send = w.find('[data-testid="composer-send"]')
    await send.trigger('pointerdown')
    vi.advanceTimersByTime(500)
    await send.trigger('pointerup')
    await send.trigger('click')
    expect(w.emitted('hold')).toHaveLength(1)
    expect(w.emitted('send')).toBeUndefined()
    await send.trigger('pointerdown')
    await send.trigger('pointerup')
    await send.trigger('click')
    expect(w.emitted('send')).toHaveLength(1)
    vi.useRealTimers()
  })

  it('insert puts words at the cursor, over a selection, and the slots show', async () => {
    const w = mount(Composer, { props: { modelValue: 'Hi there', 'onUpdate:modelValue': (v: string) => w.setProps({ modelValue: v }) }, slots: { tools: '<i class="tool" />', above: '<i class="hint" />' }, attachTo: document.body })
    const el = w.find('textarea').element as HTMLTextAreaElement
    el.setSelectionRange(3, 8)
    ;(w.vm as unknown as { insert: (s: string) => void }).insert('you')
    await w.vm.$nextTick()
    expect(w.props('modelValue')).toBe('Hi you')
    expect(w.find('.tool').exists() && w.find('.hint').exists()).toBe(true)
    w.unmount()
  })
})

describe('tryOpen', () => {
  it('tries the words, and a failure or an error is an ordinary search', async () => {
    expect(await tryOpen('  open sesame ', async (w) => w === 'open sesame')).toBe(true)
    expect(await tryOpen('wrong', async () => false)).toBe(false)
    expect(await tryOpen('boom', async () => { throw new Error('x') })).toBe(false)
    expect(await tryOpen('   ', async () => true)).toBe(false)
  })
})
