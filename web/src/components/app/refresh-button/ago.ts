import { onBeforeUnmount, onMounted, ref } from 'vue'

export type AgoParts = { key: 'justNow' } | { key: 'minutes' | 'hours'; n: number }

/**
 * "Updated x ago" (prototype `ago`): under 45s "just now", then whole minutes, then whole hours.
 * Returns the i18n key under refresh.ago.* and its count.
 */
export function agoParts(at: number, now: number): AgoParts {
  const s = Math.max(0, Math.round((now - at) / 1000))
  if (s < 45) return { key: 'justNow' }
  if (s < 3600) return { key: 'minutes', n: Math.max(1, Math.round(s / 60)) }
  return { key: 'hours', n: Math.round(s / 3600) }
}

/** A shared clock that ticks every 15s so every "x ago" on the page moves together. */
const now = ref(Date.now())
let users = 0
let timer: ReturnType<typeof setInterval> | undefined

export function useNow() {
  onMounted(() => {
    now.value = Date.now()
    if (users++ === 0) timer = setInterval(() => (now.value = Date.now()), 15000)
  })
  onBeforeUnmount(() => {
    if (--users === 0) clearInterval(timer)
  })
  return now
}
