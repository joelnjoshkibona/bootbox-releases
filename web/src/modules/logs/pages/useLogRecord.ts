import { ApiError } from '@/app/lib/api'
import { onBeforeUnmount, ref, watch, type Ref } from 'vue'

/*
 * One log record for a details page: load by uuid (aborting a load that is overtaken), keep the record while it
 * refreshes, and say why it is missing: 403 (no Logs.view), 404 (gone), 0 (the call failed).
 */
export type LogFailure = null | 403 | 404 | 0

export function useLogRecord<T>(uuid: Ref<string>, fetcher: (uuid: string, o: { signal: AbortSignal }) => Promise<T>) {
  const record = ref<T | null>(null) as Ref<T | null>
  const loading = ref(false)
  const failed = ref<LogFailure>(null)
  const updatedAt = ref(Date.now())
  let ctrl: AbortController | null = null

  async function load(keep = true) {
    ctrl?.abort()
    const c = (ctrl = new AbortController())
    loading.value = true
    if (!keep) record.value = null
    try {
      const res = await fetcher(uuid.value, { signal: c.signal })
      if (c.signal.aborted) return
      record.value = res
      failed.value = null
      updatedAt.value = Date.now()
    } catch (e) {
      if (c.signal.aborted) return
      failed.value = e instanceof ApiError && (e.status === 403 || e.status === 404) ? (e.status as 403 | 404) : 0
    } finally {
      if (ctrl === c) loading.value = false
    }
  }

  watch(uuid, () => void load(false), { immediate: true })
  onBeforeUnmount(() => ctrl?.abort())
  return { record, loading, failed, updatedAt, load }
}
