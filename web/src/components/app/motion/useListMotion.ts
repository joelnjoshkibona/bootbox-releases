import { nextTick, onBeforeUnmount, onMounted, reactive, watch } from 'vue'
import { collapseOut, reducedMotion } from '@/components/app/motion/motion'

export const RISE_ROWS = 8
export const RISE_STEP_MS = 30

/**
 * List rows: what changed between two renders of the same query decides the motion.
 * - first load: the first 8 rows rise in, 30ms apart;
 * - same query, only rows added (≤ 5): they highlight once;
 * - same query, only rows removed (≤ 20): they collapse;
 * - same query, same rows, different data (a Refresh): the changed rows flash once.
 * A changed query (filter, sort, search, scope) moves nothing.
 */
export function useListMotion<T>(rows: () => T[], keyOf: (r: T) => string, sigOf: () => string) {
  const M = reactive<{ first: boolean; live: boolean; flash: Record<string, 'new' | 'changed'> }>({ first: !reducedMotion(), live: false, flash: {} })
  const timers: Record<string, ReturnType<typeof setTimeout>> = {}
  const hash = (r: T) => {
    try {
      return JSON.stringify(r)
    } catch {
      return ''
    }
  }
  const snap = () => rows().slice(0, 200).map((r) => [keyOf(r), hash(r)] as const)
  let prev = snap()
  let prevSig = sigOf()
  function mark(k: string, kind: 'new' | 'changed') {
    clearTimeout(timers[k])
    delete M.flash[k]
    void nextTick(() => {
      M.flash[k] = kind
      timers[k] = setTimeout(() => delete M.flash[k], 1300)
    })
  }
  watch(
    () => [snap(), sigOf()] as const,
    ([now, sig]) => {
      const before = new Map(prev)
      const after = new Map(now)
      const added = now.filter(([k]) => !before.has(k)).map(([k]) => k)
      const removed = prev.filter(([k]) => !after.has(k)).map(([k]) => k)
      M.live = !reducedMotion() && sig === prevSig && !(added.length && removed.length) && added.length <= 5 && removed.length <= 20
      if (M.live && prev.length) {
        added.forEach((k) => mark(k, 'new'))
        if (!added.length && !removed.length) now.forEach(([k, h]) => before.has(k) && before.get(k) !== h && mark(k, 'changed'))
      }
      prev = now
      prevSig = sig
    },
    { flush: 'pre' },
  )
  let firstT: ReturnType<typeof setTimeout> | undefined
  onMounted(() => {
    if (M.first) firstT = setTimeout(() => (M.first = false), RISE_ROWS * RISE_STEP_MS + 450)
  })
  onBeforeUnmount(() => {
    clearTimeout(firstT)
    Object.values(timers).forEach(clearTimeout)
  })
  const rowClass = (k: string, i: number) => [M.first && i < RISE_ROWS && 'lr-rise', M.flash[k] === 'new' && 'lr-new', M.flash[k] === 'changed' && 'lr-changed']
  const rowStyle = (i: number) => (M.first && i < RISE_ROWS ? { animationDelay: `${i * RISE_STEP_MS}ms` } : undefined)
  const leave = (el: Element, done: () => void) => (M.live ? collapseOut(el, done, 180) : done())
  return { M, rowClass, rowStyle, leave, mark }
}
