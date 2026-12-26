import { local } from '@/app/data/local'
import { onChange } from '@/app/dialogs/changes'
import { isPickForm } from '@/app/dialogs/pickScope'
import { onAsked } from '@/app/lib/held'
import { onBeforeUnmount, ref, watch, type Ref } from 'vue'
import { appLog } from '@/app/device/log'

/**
 * Drafts that survive a kill (B5). A form that opens in a sheet asks `useDraft` to look after what the user types:
 *  - half a second after they stop typing, and at once when the app goes to the background, the form is saved on the phone
 *    (`/api/local/drafts/{key}`, its own database: Android can kill the app while a picker or the camera is in front);
 *  - the next time the form opens, a banner offers "Unfinished draft: Continue / Discard";
 *  - saving the form for real, or discarding, forgets the draft; signing out forgets every draft.
 *
 *   const draft = useDraft({ key: () => 'tasks.new', open: () => props.open, get: () => ({ name: name.value }), apply: (p) => { name.value = p.name } })
 *   // <DraftBanner :draft="draft" />   …   after a successful save: await draft.done()
 *
 * `get` returns what to keep (plain JSON, never secrets); `apply` puts a kept draft back. Nothing is saved until the user changes
 * something from how the form opened, and an emptied form forgets its draft.
 *
 * A form of a record (key `<module path>.<uuid>`) whose record the sync changes while it is open is never overwritten:
 * `changedElsewhere` turns on and the banner says so, and the user's values stay. A form opened over another of the same
 * key (a new task from the picker of a new task) keeps its own draft beside the first one's (`<key>.picked`).
 */
export interface Draft<T> {
  /** An unfinished draft waiting for Continue or Discard. */
  found: Ref<{ payload: T; savedAt: string } | null>
  resume: () => void
  discard: () => Promise<void>
  /** The form was saved: forget the draft. */
  done: () => Promise<void>
  /** Save now (the app is going to the background). */
  flush: () => Promise<void>
  /** The record this form edits was changed by someone else while it was open (the sync brought it): the banner says so. */
  changedElsewhere: Ref<boolean>
}

export interface DraftOptions<T> {
  key: () => string
  open: () => boolean
  get: () => T
  apply: (payload: T) => void
  /** True when there is nothing worth keeping (default: every value empty). */
  isEmpty?: (payload: T) => boolean
  /** How long to wait after the last keystroke (default 500 ms). */
  delay?: number
}

const pathOf = (module: string) => module.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase()

const blank = (v: unknown): boolean => (typeof v === 'string' && v.trim() === '') || v == null || (Array.isArray(v) && v.length === 0) || (typeof v === 'object' && v !== null && Object.values(v).every(blank))

export function useDraft<T>(opts: DraftOptions<T>): Draft<T> {
  const found = ref<{ payload: T; savedAt: string } | null>(null) as Ref<{ payload: T; savedAt: string } | null>
  const isEmpty = opts.isEmpty ?? ((p: T) => blank(p))
  let initial = ''
  let timer: ReturnType<typeof setTimeout> | undefined
  let armed = false
  let asked: (() => void) | undefined
  const changedElsewhere = ref(false)
  // a form opened from a picker keeps its draft beside the one of the form underneath (the same module's new form)
  const picked = isPickForm()
  const key = () => (picked ? `${opts.key()}.picked` : opts.key())
  let holding = false

  /* the record it edits (`<module path>.<uuid>`), changed by someone else while the form is open: never overwritten, said */
  onChange('*', (c) => {
    if (!holding || !c.elsewhere || c.change === 'created' || c.id === null) return
    const k = opts.key()
    const dot = k.indexOf('.')
    if (dot > 0 && k.slice(0, dot) === pathOf(c.module) && k.slice(dot + 1) === String(c.id)) changedElsewhere.value = true
  })

  const snapshot = () => JSON.stringify(opts.get())

  async function save() {
    clearTimeout(timer)
    timer = undefined
    if (!armed || !opts.open() || found.value) return
    const payload = opts.get()
    const k = key()
    try {
      if (isEmpty(payload) || snapshot() === initial) await local(`/drafts/${encodeURIComponent(k)}`, { method: 'DELETE' })
      else await local(`/drafts/${encodeURIComponent(k)}`, { method: 'PUT', body: { payload } })
    } catch (e) {
      appLog.warn('draft', `could not keep ${k}: ${e instanceof Error ? e.message : 'unknown'}`)
    }
  }

  async function forget() {
    clearTimeout(timer)
    timer = undefined
    armed = false
    found.value = null
    try {
      await local(`/drafts/${encodeURIComponent(key())}`, { method: 'DELETE' })
    } catch {
      /* nothing was kept, or the phone's server is not there (a browser) */
    }
  }

  watch(
    () => opts.open(),
    async (open) => {
      clearTimeout(timer)
      asked?.()
      asked = open ? onAsked('draft', () => void forget()) : undefined // sent for approval: the request holds what was typed
      armed = false
      found.value = null
      changedElsewhere.value = false
      holding = open
      if (!open) return
      // the form resets itself when it opens; what it holds right after that is "untouched". Taken now, not after the
      // phone's server has answered below: a user who types while it is still answering must not make their own
      // typing the untouched form (that draft was never kept). A microtask, not a timer: it runs once this render's
      // watchers (the form's reset among them) are done and before any keystroke can arrive. Chrome runs input ahead of
      // timers, so with setTimeout(0) a fast first keystroke on a busy phone became "untouched" and was never kept
      // (the sync end-to-end test's draft wait, flaky under load).
      const settled = new Promise<void>((resolve) =>
        queueMicrotask(() => {
          initial = snapshot()
          resolve()
        }),
      )
      try {
        const kept = await local<{ payload: T; saved_at: string } | null>(`/drafts/${encodeURIComponent(key())}`)
        if (kept && !isEmpty(kept.payload)) found.value = { payload: kept.payload, savedAt: kept.saved_at }
      } catch {
        /* no phone server (a browser): nothing to offer */
      }
      await settled
      if (!opts.open()) return
      armed = true
      // typed before it was armed (and nothing older is offered): keep it as if it had just been typed
      if (!found.value && snapshot() !== initial) timer = setTimeout(() => void save(), opts.delay ?? 500)
    },
    { immediate: true },
  )

  watch(snapshot, () => {
    if (!armed || found.value) return
    clearTimeout(timer)
    timer = setTimeout(() => void save(), opts.delay ?? 500)
  })

  const onHide = () => {
    if (document.hidden) void save()
  }
  document.addEventListener('visibilitychange', onHide)
  onBeforeUnmount(() => {
    asked?.()
    holding = false
    document.removeEventListener('visibilitychange', onHide)
    clearTimeout(timer)
  })

  return {
    found,
    resume() {
      const f = found.value
      if (!f) return
      found.value = null
      opts.apply(f.payload)
      // the draft was put back: further changes are saved over it (the form as it opened stays the "untouched" one)
    },
    discard: forget,
    done: forget,
    flush: save,
    changedElsewhere,
  }
}

/** Signing out: every draft on this phone goes. */
export async function forgetAllDrafts(): Promise<void> {
  try {
    await local('/drafts', { method: 'DELETE' })
  } catch {
    /* no phone server (a browser) */
  }
}
