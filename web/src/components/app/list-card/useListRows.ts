import { computed, onBeforeUnmount, reactive } from 'vue'
import type { ListColumn, ListRowsProps } from '@/components/app/list-card/types'
import { useListMotion } from '@/components/app/motion'

/** Controls inside a row keep their own press. */
const CONTROLS = 'button,a,input,select,textarea,label,[role=combobox],[data-stop]'
const LONG_PRESS_MS = 500

export const cellText = <T>(c: ListColumn<T>, r: T): string => {
  const v = c.text(r)
  return v === null || v === undefined ? '' : String(v)
}
/** A number: at the right, its digits lined up. */
export const atRight = (c: ListColumn) => !!(c.hero || c.right)

/**
 * What a press does, the same in every view of a list: open the record; tick it while batch mode is on; start batch
 * mode with it ticked on a long press on a touch screen; sort by a header; show the rest of a record's columns.
 */
export function useListRows<T>(p: ListRowsProps<T>, open: (row: T) => void) {
  const batch = computed(() => p.list?.batch ?? null)
  const batchOn = computed(() => !!batch.value?.on)
  const ticked = (r: T) => !!batch.value?.isTicked(r)
  const keyOf = (r: T) => String(p.rowKey(r))
  const name = computed(() => p.columns.find((c) => c.identity) ?? p.columns[0])
  const flags = computed(() => p.columns.filter((c) => c.flag))

  let timer: ReturnType<typeof setTimeout> | undefined
  let held = false
  let touch = false
  const pressEnd = () => clearTimeout(timer)
  function pressStart(e: PointerEvent, r: T) {
    touch = e.pointerType !== 'mouse'
    const b = batch.value
    if (!b || batchOn.value || !b.usable() || !touch) return
    held = false
    clearTimeout(timer)
    timer = setTimeout(() => {
      held = true
      b.start(r)
      navigator.vibrate?.(15)
    }, LONG_PRESS_MS)
  }
  onBeforeUnmount(pressEnd)
  /** The long press is the list's, not the browser's menu. */
  function onMenu(e: Event) {
    if (touch && batch.value?.usable()) e.preventDefault()
  }
  function onRow(e: Event, r: T) {
    if (held) {
      held = false
      return
    }
    const on = e.target as HTMLElement | null
    if (batchOn.value) {
      if (!on?.closest('a,[data-stop]')) batch.value!.tick(r)
      return
    }
    if (p.clickable && !on?.closest(CONTROLS)) open(r)
  }
  const press = (r: T) => ({ click: (e: Event) => onRow(e, r), pointerdown: (e: PointerEvent) => pressStart(e, r), pointerup: pressEnd, pointerleave: pressEnd, pointercancel: pressEnd, contextmenu: onMenu })

  function sortBy(c: ListColumn<T>) {
    const l = p.list
    if (!l || !c.sort) return
    if (l.sort.value === c.sort) l.setSort(c.sort, l.order.value === 'asc' ? 'desc' : 'asc')
    else l.setSort(c.sort, 'asc')
  }

  /** Which records show their other columns: page state, never remembered. */
  const opened = reactive<Record<string, boolean>>({})
  const isOpen = (r: T) => !!opened[keyOf(r)]
  const toggle = (r: T) => (opened[keyOf(r)] = !isOpen(r))
  function toggleAll(on: boolean) {
    for (const r of p.rows) opened[keyOf(r)] = on
  }

  /* the first load rises in; on the same query a new row highlights, a changed row flashes, a removed row leaves */
  const query = () => {
    const l = p.list
    return l ? JSON.stringify([l.filters.value, l.sort.value, l.order.value, l.search.value]) : ''
  }
  const motion = useListMotion(() => p.rows, keyOf, query)
  return { batch, batchOn, ticked, keyOf, name, flags, press, onRow, sortBy, isOpen, toggle, toggleAll, motion }
}
