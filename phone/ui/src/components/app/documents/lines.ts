import { intl } from '@/app/i18n'
import { formatAmount } from '@/app/lib/numbers'
import { computed, reactive } from 'vue'

/*
 * Documents with lines, on a phone: a document's lines added from the item catalog. One model the catalog, the quantity sheet, the lines
 * bar and the lines sheet share; the document's form saves it with its header (one draft, one save; the server recomputes).
 */

/** An item the catalog offers: the product's own record, mapped by the module. */
export interface CatalogItem {
  id: string
  name: string
  sku?: string
  barcode?: string
  category?: string
  /** Unit price (left out for quantities-only kinds). */
  price?: number
  /** What is in stock; left out when the kind does not track it. */
  stock?: number
}

export interface DocLine {
  id: string
  qty: number
  price: number
}

export type LinesModel = ReturnType<typeof useLines>

/** The lines of one document. */
export function useLines(initial: DocLine[] = []) {
  const state = reactive({ lines: [...initial] as DocLine[] })
  const qty = (id: string) => state.lines.find((l) => l.id === id)?.qty ?? 0
  /** The line's own price (undefined when the item has no line). */
  const price = (id: string) => state.lines.find((l) => l.id === id)?.price
  /** Sets an item's quantity (0 removes the line); the same item never gets a second line. */
  function set(id: string, q: number, price = 0) {
    const i = state.lines.findIndex((l) => l.id === id)
    if (q <= 0) {
      if (i >= 0) state.lines.splice(i, 1)
      return
    }
    if (i >= 0) state.lines[i] = { ...state.lines[i]!, qty: q, price }
    else state.lines.push({ id, qty: q, price })
  }
  const remove = (id: string) => set(id, 0)
  const total = computed(() => state.lines.reduce((t, l) => t + l.qty * l.price, 0))
  const units = computed(() => state.lines.reduce((t, l) => t + l.qty, 0))
  /** The VAT inside the total when prices include VAT: the sum of each line's, as the server works it out. */
  const vatIn = (rate: number) => state.lines.reduce((t, l) => t + vatInside(r2(l.qty * l.price), rate), 0)
  return { state, qty, price, set, remove, total, units, vatIn }
}

/** To 2 decimals, half away from zero. */
export const r2 = (v: number) => (Math.sign(v) * Math.round(Math.abs(v) * 100 + 1e-9)) / 100

/** Prices including VAT: the VAT inside a total, total × rate / (100 + rate), to 2 decimals. */
export const vatInside = (total: number, rate: number) => r2((total * rate) / (100 + rate))

export type LimitReason = 'stock' | 'room' | null

/**
 * The most this item's line may hold, and which limit sets it. `maxBy: 'stock'` caps at the stock; `room` is a money
 * ceiling for the whole document (what is left of a credit limit), less what the other lines already take.
 */
export function lineLimit(o: { item: CatalogItem; maxBy?: 'stock' | null; room?: number | null; otherLinesTotal?: number }): { max: number; reason: LimitReason } {
  let max = Infinity
  let reason: LimitReason = null
  if (o.maxBy === 'stock' && typeof o.item.stock === 'number') {
    max = Math.max(0, o.item.stock)
    reason = 'stock'
  }
  if (typeof o.room === 'number' && o.item.price && o.item.price > 0) {
    const byMoney = Math.max(0, Math.floor((o.room - (o.otherLinesTotal ?? 0)) / o.item.price))
    if (byMoney < max) {
      max = byMoney
      reason = 'room'
    }
  }
  return { max, reason }
}

/** Whole numbers with thousands separators (quantities, prices in the smallest unit the product shows). */
export const formatNumber = (n: number): string => (Number.isFinite(n) ? Math.round(n).toLocaleString(intl()) : '')

/** A document's line as the API keeps it and the phone's copy holds it. */
export interface SavedLine {
  /** The phone's own key for the line (distinct within the document); the server keeps its uuid. */
  id?: string
  uuid?: string
  item_id: number | string
  qty: number | string
  price?: number | string | null
  disc?: number | string | null
  vat?: number | string | null
  item?: Record<string, unknown> | null
}

/** A line without a VAT rate takes this one, as the server's LineMaths does. */
export const DEFAULT_VAT = 18
const num = (v: unknown) => (v === null || v === undefined || v === '' ? 0 : Number(v))

/**
 * One line's figures, the same as the web's lineCalc and the server's LineMaths: before VAT (the default) quantity ×
 * price less the discount %, plus VAT % on it; prices including VAT, the total is rounded and VAT taken out of it.
 */
export function lineCalc(l: Pick<SavedLine, 'qty' | 'price' | 'disc' | 'vat'>, inc = false) {
  const qty = num(l.qty)
  const price = num(l.price)
  const disc = num(l.disc)
  const vat = l.vat === null || l.vat === undefined || l.vat === '' ? DEFAULT_VAT : Number(l.vat)
  const gross = qty * price
  if (inc) {
    const total = r2(gross * (1 - disc / 100))
    const tax = r2((total * vat) / (100 + vat))
    return { qty, net: r2(total - tax), tax, total }
  }
  const net = gross * (1 - disc / 100)
  const tax = (net * vat) / 100
  return { qty, net, tax, total: net + tax }
}

/** A document's totals from its lines, rounded as the server rounds them. */
export function linesTotals(lines: Pick<SavedLine, 'qty' | 'price' | 'disc' | 'vat'>[], inc = false) {
  const t = lines.reduce<{ qty: number; net: number; tax: number; total: number }>((t, l) => {
    const c = lineCalc(l, inc)
    return { qty: t.qty + c.qty, net: t.net + c.net, tax: t.tax + c.tax, total: t.total + c.total }
  }, { qty: 0, net: 0, tax: 0, total: 0 })
  return { qty: t.qty, net: r2(t.net), tax: r2(t.tax), total: r2(t.total) }
}

/** "1 line · 2 units", "3 lines · 1 unit": each count with its own singular or plural (and in Swahili). */
type Translate = (key: string, named: Record<string, unknown>, plural?: number) => string
export function linesSummary(t: Translate, lines: number, units: number): string {
  return t('phone.lines.summary', { lines: t('phone.lines.lineCount', { n: lines }, lines), units: t('phone.lines.unitCount', { n: formatNumber(units) }, units) })
}

/**
 * The top of a document's record page (RecordPage's `top`): its total, large. The record's own once the server has worked it
 * out, else from its lines (made on the phone). Nothing while it is being read.
 */
export function documentTop(t: (key: string) => string, record: { total?: unknown; lines?: SavedLine[] | null } | null | undefined, pricesIncludeVat = false): { label: string; amount: string } | undefined {
  if (!record) return undefined
  const own = record.total !== null && record.total !== undefined && record.total !== ''
  return { label: t('phone.lines.totalIncl'), amount: formatAmount(own ? record.total : linesTotals(record.lines ?? [], pricesIncludeVat).total, 2) }
}
