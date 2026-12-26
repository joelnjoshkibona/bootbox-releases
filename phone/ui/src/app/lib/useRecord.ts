import { ApiError } from '@/app/lib/api'
import { connection } from '@/app/lib/connection'
import { readsOf } from '@/app/data'
import { onChange } from '@/app/dialogs/changes'
import { onBeforeUnmount, ref, shallowRef, watch, type Ref } from 'vue'

/**
 * One record for a record page (a task, a quote): `load()` reads it, `reload()` again (after a change). A 404 or 403
 * is "not found" (the page says so, with a way out); anything else keeps what was shown and says it could not refresh.
 * Back from No connection reads it again.
 *
 * A read through the data layer (data.view) names its record, so the page hears that record's changes
 * (app/dialogs/changes.ts: a sheet on top saved it, the sync brought it, a record that belongs to it changed) and reads it
 * again quietly: what is shown stays until the answer is in, and the open tab and the scroll with it.
 */
export function useRecord<T>(read: (signal: AbortSignal) => Promise<T>, key?: Ref<unknown>) {
  const record = shallowRef<T | null>(null)
  const loading = ref(true)
  const notFound = ref(false)
  const failed = ref(false)
  let ctl: AbortController | null = null
  let heard: { module: string; id: string } | null = null
  let stop: (() => void) | null = null

  /** Listens to the record the read asked for (a page that moves to another record listens to that one). */
  function listen(asked: { module: string; id: string }[]) {
    const r = asked[0]
    if (!r || (heard && heard.module === r.module && heard.id === r.id)) return
    stop?.()
    heard = r
    stop = onChange(r.module, (c) => {
      if (c.repeat || !heard) return
      const shown = record.value as { uuid?: unknown; id?: unknown } | null
      const mine = c.id === null || String(c.id) === heard.id || (shown && (String(c.id) === String(shown.uuid) || (shown.id != null && String(c.id) === String(shown.id))))
      if (mine) void load(true)
    })
  }

  async function load(quiet = false) {
    ctl?.abort()
    ctl = new AbortController()
    const mine = ctl
    if (!quiet) loading.value = true
    failed.value = false
    try {
      const { result, records } = readsOf(() => read(mine.signal))
      listen(records)
      const r = await result
      if (mine.signal.aborted) return
      record.value = r
      notFound.value = false
    } catch (e) {
      if ((e as { name?: string })?.name === 'AbortError') return
      if (e instanceof ApiError && (e.status === 404 || e.status === 403)) notFound.value = true
      else failed.value = !quiet || record.value === null
    } finally {
      if (ctl === mine) loading.value = false
    }
  }
  if (key) watch(key, () => void load())
  watch(() => connection.reloads, () => void load())
  onBeforeUnmount(() => {
    ctl?.abort()
    stop?.()
  })
  return { record, loading, notFound, failed, load: () => load(), reload: () => load(), set: (r: T) => (record.value = r) }
}
