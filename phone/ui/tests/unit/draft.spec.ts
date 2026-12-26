import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, defineComponent, h, nextTick, ref } from 'vue'

/* B5: a form keeps what is typed on the phone, offers it back after a kill, and forgets it when saved or discarded. */
const store = vi.hoisted(() => ({ rows: new Map<string, { payload: unknown; saved_at: string }>(), calls: [] as string[], gate: null as Promise<void> | null }))
vi.mock('@/app/data/local', () => ({
  local: async (path: string, o: { method?: string; body?: { payload: unknown } } = {}) => {
    const key = decodeURIComponent(path.replace('/drafts/', ''))
    const method = o.method ?? 'GET'
    store.calls.push(`${method} ${path}`)
    if (method === 'GET' && store.gate) await store.gate
    if (path === '/drafts' && method === 'DELETE') return void store.rows.clear()
    if (method === 'PUT') return void store.rows.set(key, { payload: o.body!.payload, saved_at: '2026-11-08T10:00:00+03:00' })
    if (method === 'DELETE') return void store.rows.delete(key)
    return store.rows.get(key) ?? null
  },
}))

import { forgetAllDrafts, useDraft } from '@/app/draft/useDraft'
import { PICK_FORM } from '@/app/dialogs/pickScope'

const flushAll = async () => {
  for (let i = 0; i < 6; i++) {
    await Promise.resolve()
    await nextTick()
    await vi.advanceTimersByTimeAsync(0)
  }
}

/** Mounts a tiny form so the composable runs inside a component (it registers listeners on mount). */
function mountForm(initial: { name: string }, key = 'tasks.new', fromPicker = false) {
  const open = ref(false)
  const name = ref(initial.name)
  let draft!: ReturnType<typeof useDraft<{ name: string }>>
  const Form = defineComponent({
    setup() {
      draft = useDraft({ key: () => key, open: () => open.value, get: () => ({ name: name.value }), apply: (p) => (name.value = p.name) })
      return () => h('div')
    },
  })
  const app = createApp(Form)
  if (fromPicker) app.provide(PICK_FORM, true)
  app.mount(document.createElement('div'))
  return { open, name, draft: () => draft }
}

beforeEach(() => {
  vi.useFakeTimers()
  store.rows.clear()
  store.calls = []
  store.gate = null
})
afterEach(() => vi.useRealTimers())

describe('useDraft', () => {
  it('keeps the form half a second after typing stops, and nothing while it is untouched', async () => {
    const f = mountForm({ name: '' })
    f.open.value = true
    await flushAll()
    await vi.advanceTimersByTimeAsync(1000)
    expect(store.calls.filter((c) => c.startsWith('PUT'))).toEqual([])

    f.name.value = 'Count the shelves'
    await nextTick()
    await vi.advanceTimersByTimeAsync(400)
    expect(store.rows.size).toBe(0)
    await vi.advanceTimersByTimeAsync(200)
    expect(store.rows.get('tasks.new')?.payload).toEqual({ name: 'Count the shelves' })
  })

  it('keeps what is typed while the phone\'s server is still answering whether a draft exists', async () => {
    let release!: () => void
    store.gate = new Promise<void>((resolve) => (release = resolve))
    const f = mountForm({ name: '' })
    f.open.value = true
    await flushAll() // the form is open and "untouched"; the answer is still on its way

    f.name.value = 'Typed too early'
    await nextTick()
    release()
    await flushAll()
    await vi.advanceTimersByTimeAsync(600)
    expect(store.rows.get('tasks.new')?.payload).toEqual({ name: 'Typed too early' })
  })

  it('keeps a keystroke that arrives before any timer has run (Chrome runs input ahead of timers)', async () => {
    const f = mountForm({ name: '' })
    f.open.value = true
    await nextTick() // the open renders; no timer has run yet
    await Promise.resolve()
    f.name.value = 'First key'
    await nextTick()
    await flushAll()
    await vi.advanceTimersByTimeAsync(600)
    expect(store.rows.get('tasks.new')?.payload).toEqual({ name: 'First key' })
  })

  it('saves at once when the app goes to the background', async () => {
    const f = mountForm({ name: '' })
    f.open.value = true
    await flushAll()
    f.name.value = 'Half a thought'
    await nextTick()
    Object.defineProperty(document, 'hidden', { value: true, configurable: true })
    document.dispatchEvent(new Event('visibilitychange'))
    await flushAll()
    expect(store.rows.get('tasks.new')?.payload).toEqual({ name: 'Half a thought' })
    Object.defineProperty(document, 'hidden', { value: false, configurable: true })
  })

  it('offers a kept draft when the form opens again, puts it back on Continue and forgets it on Discard or when done', async () => {
    store.rows.set('tasks.new', { payload: { name: 'Left over' }, saved_at: '2026-11-08T09:00:00+03:00' })
    const f = mountForm({ name: '' })
    f.open.value = true
    await flushAll()
    expect(f.draft().found.value?.payload).toEqual({ name: 'Left over' })
    expect(store.calls.filter((c) => c.startsWith('PUT'))).toEqual([])

    f.draft().resume()
    expect([f.name.value, f.draft().found.value]).toEqual(['Left over', null])

    f.open.value = false
    await flushAll()
    f.open.value = true
    await flushAll()
    expect(f.draft().found.value).not.toBeNull()
    await f.draft().discard()
    expect([f.draft().found.value, store.rows.size]).toEqual([null, 0])

    store.rows.set('tasks.new', { payload: { name: 'Another' }, saved_at: '2026-11-08T09:00:00+03:00' })
    await f.draft().done()
    expect(store.rows.size).toBe(0)
  })

  it('forgets the draft when the form is emptied, and ignores an empty kept one', async () => {
    store.rows.set('tasks.new', { payload: { name: '  ' }, saved_at: '2026-11-08T09:00:00+03:00' })
    const f = mountForm({ name: '' })
    f.open.value = true
    await flushAll()
    expect(f.draft().found.value).toBeNull()

    f.name.value = 'typed'
    await nextTick()
    await vi.advanceTimersByTimeAsync(600)
    expect(store.rows.get('tasks.new')?.payload).toEqual({ name: 'typed' })
    f.name.value = ''
    await nextTick()
    await vi.advanceTimersByTimeAsync(600)
    expect(store.rows.has('tasks.new')).toBe(false)
  })

  it('does not save over a draft that is waiting for an answer, and signing out forgets every draft', async () => {
    store.rows.set('tasks.new', { payload: { name: 'Waiting' }, saved_at: '2026-11-08T09:00:00+03:00' })
    const f = mountForm({ name: '' })
    f.open.value = true
    await flushAll()
    f.name.value = 'new typing'
    await nextTick()
    await vi.advanceTimersByTimeAsync(1000)
    expect(store.rows.get('tasks.new')?.payload).toEqual({ name: 'Waiting' })
    await forgetAllDrafts()
    expect(store.rows.size).toBe(0)
  })

  it('a new form opened from the picker of a new form of the same module keeps its draft beside the first one', async () => {
    store.rows.set('tasks.new', { payload: { name: 'The first form' }, saved_at: '2026-11-08T09:00:00+03:00' })
    const over = mountForm({ name: '' }, 'tasks.new', true)
    over.open.value = true
    await flushAll()
    expect(over.draft().found.value).toBeNull() // the first form's draft is not offered here
    over.name.value = 'The one on top'
    await nextTick()
    await vi.advanceTimersByTimeAsync(600)
    await over.draft().done() // saved: its own draft goes, the first form's stays
    expect([...store.rows].map(([k, v]) => [k, v.payload])).toEqual([['tasks.new', { name: 'The first form' }]])
  })
})
