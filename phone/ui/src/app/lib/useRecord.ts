import { ApiError } from '@/app/lib/api'
import { connection } from '@/app/lib/connection'
import { onBeforeUnmount, ref, shallowRef, watch, type Ref } from 'vue'

/**
 * One record for a record page (a task, a quote): `load()` reads it, `reload()` again (after a change). A 404 or 403
 * is "not found" (the page says so, with a way out); anything else keeps what was shown and says it could not refresh.
 * Back from No connection reads it again.
 */
export function useRecord<T>(read: (signal: AbortSignal) => Promise<T>, key?: Ref<unknown>) {
  const record = shallowRef<T | null>(null)
  const loading = ref(true)
  const notFound = ref(false)
  const failed = ref(false)
  let ctl: AbortController | null = null

  async function load() {
    ctl?.abort()
    ctl = new AbortController()
    const mine = ctl
    loading.value = true
    failed.value = false
    try {
      const r = await read(mine.signal)
      if (mine.signal.aborted) return
      record.value = r
      notFound.value = false
    } catch (e) {
      if ((e as { name?: string })?.name === 'AbortError') return
      if (e instanceof ApiError && (e.status === 404 || e.status === 403)) notFound.value = true
      else failed.value = true
    } finally {
      if (ctl === mine) loading.value = false
    }
  }
  if (key) watch(key, () => void load())
  watch(() => connection.reloads, () => void load())
  onBeforeUnmount(() => ctl?.abort())
  return { record, loading, notFound, failed, load, reload: load, set: (r: T) => (record.value = r) }
}
