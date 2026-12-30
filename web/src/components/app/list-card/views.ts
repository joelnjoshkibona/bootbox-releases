import { computed, reactive, type ComputedRef, type InjectionKey, type ShallowRef } from 'vue'
import { getActivePinia } from 'pinia'
import { useIsPhone } from '@/app/composables/useIsPhone'
import { productSettings } from '@/app/product'
import { useAuthStore } from '@/app/stores/auth'
import type { MenuItem } from '@/components/ui/dropdown-menu'
import type { ListColumn, ListView } from '@/components/app/list-card/types'

/*
 * How each user looks at each list: the view (full table, fit table, cards), the columns they show and their order,
 * and the row height. Remembered in this browser, per user and per list, and the view for phones apart. Never in the
 * URL: a copied link opens the same records in the reader's own view.
 */
export interface ListColumnsChoice {
  /** The column keys in the user's order, without the name (always first). */
  order?: string[]
  /** The columns the user hides. */
  off?: string[]
  compact?: boolean
}
/** What a list is known by here: its own key, else its noun. */
export type ViewedList = { key?: string; noun?: string; view?: ListView; compact?: boolean } | null | undefined

export const LIST_VIEWS: { id: ListView; icon: string }[] = [
  { id: 'full', icon: 'Table2' },
  { id: 'fit', icon: 'Rows3' },
  { id: 'cards', icon: 'LayoutGrid' },
]
export const LIST_VIEWS_KEY = 'bootbox.list-views'
/** Priority of the line under the name where it is a column (compact rows, a phone): the first to go. */
const META_PRIORITY = 50
/** A name wraps before it takes more than this share of a fit table from the other columns. */
const NAME_SHARE = 0.45
const NAME_MIN = 160
/** On a phone a column beside a name goes before the name would need more lines than this. */
const NAME_LINES = 1.8
/** A cell's own room beside its text, in px. */
const NAME_PAD = 30

function read(): Record<string, unknown> {
  try {
    const v: unknown = JSON.parse(localStorage.getItem(LIST_VIEWS_KEY) ?? '{}')
    return v && typeof v === 'object' && !Array.isArray(v) ? (v as Record<string, unknown>) : {}
  } catch {
    return {}
  }
}
const saved = reactive<Record<string, unknown>>(read())
function keep(key: string, value: unknown) {
  if (value === undefined) delete saved[key]
  else saved[key] = value
  try {
    localStorage.setItem(LIST_VIEWS_KEY, JSON.stringify(saved))
  } catch {
    /* private browsing: the choice lasts until the page closes */
  }
}
const isView = (v: unknown): v is ListView => LIST_VIEWS.some((x) => x.id === v)

/** The user and the list a choice belongs to. A list with neither key nor noun (a bare ListRows) keeps nothing. */
function owner(list: () => ViewedList): ComputedRef<string> {
  const auth = getActivePinia() ? useAuthStore() : null
  return computed(() => {
    const l = list()
    const name = l?.key ?? l?.noun
    return name ? `${auth?.user?.uuid ?? ''}|${name}` : ''
  })
}

/** Where lists start on a wide screen: the product's view (src/product/settings.json), else the fit table. */
const productView: ListView = isView(productSettings.list_view) ? productSettings.list_view : 'fit'

/** The view of a list: the user's choice, else cards on a phone and elsewhere the list's own start, then the product's. */
export function useListView(list: () => ViewedList) {
  const phone = useIsPhone()
  const at = owner(list)
  const key = computed(() => `${phone.value ? 'phone' : 'view'}|${at.value}`)
  const view = computed<ListView>(() => {
    const mine = at.value ? saved[key.value] : undefined
    return isView(mine) ? mine : phone.value ? 'cards' : (list()?.view ?? productView)
  })
  return { view, setView: (v: ListView) => at.value && keep(key.value, v) }
}

/** The module's columns in the user's order: the name first, a column the user never ordered last. */
export function orderColumns<T>(cols: ListColumn<T>[], choice: ListColumnsChoice): ListColumn<T>[] {
  const order = choice.order
  if (!order) return cols
  const at = (c: ListColumn<T>) => {
    const i = order.indexOf(c.key)
    return i < 0 ? order.length : i
  }
  return [...cols.filter((c) => c.identity), ...cols.filter((c) => !c.identity).sort((a, b) => at(a) - at(b))]
}

/**
 * The columns this user sees. Once they have ordered them, the last ones go behind "+N more" first; until then the
 * module's priorities decide.
 */
export function chosenColumns<T>(cols: ListColumn<T>[], choice: ListColumnsChoice): ListColumn<T>[] {
  const off = choice.off ?? []
  const shown = orderColumns(cols, choice).filter((c) => c.identity || c.flag || !off.includes(c.key))
  return choice.order ? shown.map((c, i) => (c.identity || c.hero || c.flag ? c : { ...c, priority: i + 2 })) : shown
}

/** A user's own columns for one list. */
export function useListColumns(list: () => ViewedList) {
  const at = owner(list)
  const key = computed(() => `cols|${at.value}`)
  const choice = computed<ListColumnsChoice>(() => {
    const v = at.value ? saved[key.value] : undefined
    return v && typeof v === 'object' ? (v as ListColumnsChoice) : {}
  })
  const save = (change: ListColumnsChoice) => at.value && keep(key.value, { ...choice.value, ...change })
  /** The row height: the user's choice, else the list's own start. */
  const compact = computed(() => choice.value.compact ?? !!list()?.compact)
  return { choice, compact, save, resetColumns: () => save({ order: undefined, off: undefined }) }
}

/** The columns a table draws: without flags (beside the name) and, in compact rows and on a phone, with the line under the name as one. */
export function tableColumns<T>(cols: ListColumn<T>[], line: { asColumn: boolean; text?: (row: T) => string; label: string; used: boolean }): ListColumn<T>[] {
  const all = cols.filter((c) => !c.flag)
  const text = line.text
  if (!line.asColumn || !text || !line.used) return all
  return all.flatMap((c) => (c.identity ? [c, { key: '__line', label: line.label, priority: META_PRIORITY, muted: true, text: (r: T) => text(r) || '' }] : [c]))
}

export interface FitResult<T> {
  live: ListColumn<T>[]
  /** Behind "+N more", the most important first. */
  folded: ListColumn<T>[]
  /** The widest the name may be, in px; 0 when nothing is measured. */
  nameMax: number
}

/**
 * Which columns fit whole. `widths` holds each column's natural width as the page drew it. The highest priority
 * number goes first, and of equal ones the last; the name and the number always stay. A very long name wraps before it takes the others' room; with
 * `nameFirst` (a phone; the px beside the name's text, its icon) a column goes before the name would need a third line.
 */
export function fitColumns<T>(cols: ListColumn<T>[], widths: Record<string, number>, room: number, extra: { fixed?: number; whenFolded?: number; nameFirst?: number } = {}): FitResult<T> {
  const live = new Set(cols.map((c) => c.key))
  const w = (c: ListColumn<T>) => widths[c.key] ?? 0
  const name = cols.find((c) => c.identity)
  const nameW = name ? Math.min(w(name), Math.max(NAME_MIN, room * NAME_SHARE)) : 0
  const sum = () => (extra.fixed ?? 0) + (live.size < cols.length ? (extra.whenFolded ?? 0) : 0) + cols.filter((c) => live.has(c.key)).reduce((s, c) => s + (c === name ? nameW : w(c)), 0)
  const drop = () => {
    const next = cols.filter((c) => live.has(c.key) && !c.identity && !c.hero).sort((a, b) => b.priority - a.priority || cols.indexOf(b) - cols.indexOf(a))[0]
    if (next) live.delete(next.key)
    return !!next
  }
  let more = true
  while (more && sum() > room) more = drop()
  if (name && extra.nameFirst !== undefined) {
    const beside = extra.nameFirst + NAME_PAD
    const lines = () => (w(name) - beside) / Math.max(1, room - sum() + nameW - beside)
    while (more && lines() > NAME_LINES) more = drop()
  }
  return {
    live: cols.filter((c) => live.has(c.key)),
    folded: cols.filter((c) => !live.has(c.key)).sort((a, b) => a.priority - b.priority),
    nameMax: Math.max(90, room - sum() + nameW - NAME_PAD),
  }
}

/** An entry of a list's More menu. */
export type ListMenuItem = MenuItem & { run: () => void }
/**
 * What the parts of a ListCard tell its toolbar: the columns of the rows in it (null while the card draws something
 * else) and what its ListShare adds to the More menu.
 */
export const LIST_CARD: InjectionKey<{ columns: ShallowRef<(() => ListColumn[]) | null>; share: ShallowRef<(() => ListMenuItem[]) | null> }> = Symbol('listCard')
