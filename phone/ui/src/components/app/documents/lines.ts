import { intl } from '@/app/i18n'
import { formatAmount, formatQuantity } from '@/app/lib/numbers'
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
  /** Sold in parts, by weight or length: its quantity takes up to 3 decimals. Any other item is counted whole. */
  parts?: boolean
  /** What is in stock; left out when the kind does not track it. */
  stock?: number
}

export interface DocLine {
  id: string
  qty: number
  price: number
  /** The line's own VAT rate and discount, when it came with them (a line made on the web); changing the quantity keeps them. */
  vat?: number | string | null
  disc?: number | string | null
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
  /** The line of an item, if it has one. */
  const line = (id: string) => state.lines.find((l) => l.id === id)
  const total = computed(() => state.lines.reduce((t, l) => t + l.qty * l.price, 0))
  const units = computed(() => state.lines.reduce((t, l) => t + l.qty, 0))
  /** The VAT inside the total when prices include VAT: the sum of each line's, as the server works it out. */
  const vatIn = (rate: number) => state.lines.reduce((t, l) => t + vatInside(r2(l.qty * l.price), rate), 0)
  return { state, qty, price, line, set, remove, total, units, vatIn }
}

/** To 2 decimals, half away from zero. */
export const r2 = (v: number) => (Math.sign(v) * Math.round(Math.abs(v) * 100 + 1e-9)) / 100

/** Prices including VAT: the VAT inside a total, total × rate / (100 + rate), to 2 decimals. */
export const vatInside = (total: number, rate: number) => r2((total * rate) / (100 + rate))

/** The most of an item that fits: whole ones, or thousandths of one sold in parts. */
const floorQty = (n: number, parts?: boolean) => (parts ? Math.floor(n * 1000 + 1e-9) / 1000 : Math.floor(n))

/**
 * A quantity as it is typed: the number, and the text the field then shows (thousands grouped). An item sold in parts
 * keeps up to 3 decimals. A whole one takes what is before the point, and the point stays in the field while typing:
 * taken away at once, the next digit would join the ones before it, and 2.5 would be 25.
 */
export function typedQty(raw: string, parts = false): { qty: number; text: string } {
  const [whole = '', ...rest] = raw.replace(/[^\d.]/g, '').split('.')
  const point = rest.length > 0
  const dec = parts ? rest.join('').slice(0, 3) : ''
  const digits = whole.replace(/^0+(?=\d)/, '')
  return { qty: Number(`${digits || 0}.${dec || 0}`), text: digits.replace(/\B(?=(\d{3})+$)/g, ',') + (point ? `.${dec}` : '') }
}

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
    const byMoney = Math.max(0, floorQty((o.room - (o.otherLinesTotal ?? 0)) / o.item.price, o.item.parts))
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

/** How VAT shows: '' (as the prices say) · beside: each line's amount before VAT, its own VAT beside it · none: the business charges none. */
export type VatMode = '' | 'beside' | 'none'

/** A document's VAT, as its module says it: the same three props as the web's DocLines. */
export interface DocVat {
  /** The unit price includes VAT; VAT is taken out of each line. */
  pricesIncludeVat?: boolean
  /** Prices before VAT: each line shows its amount before VAT and its own VAT beside it, both rounded per line. */
  vatBeside?: boolean
  /** The business charges no VAT: no VAT shows anywhere and a saved line has VAT 0. */
  noVat?: boolean
  /** A line's discount is an amount of money, not a percent (the model's LINES say 'discount' => 'amount'). */
  discountAmount?: boolean
}

/** The maths a document's props ask for, read as the web's DocLines reads them: no VAT wins, and VAT beside needs prices before VAT. */
export function vatOf(v: DocVat | boolean = false): { inc: boolean; mode: VatMode; money: boolean } {
  const d = typeof v === 'boolean' ? { pricesIncludeVat: v } : v
  const inc = !!d.pricesIncludeVat && !d.noVat
  return { inc, mode: d.noVat ? 'none' : d.vatBeside && !inc ? 'beside' : '', money: !!d.discountAmount }
}

/**
 * One line's figures, the same as the web's lineCalc and the server's LineMaths: before VAT (the default) quantity ×
 * price less the discount %, plus VAT % on it; prices including VAT, the total is rounded and VAT taken out of it.
 * `beside` rounds the amount before VAT and its VAT per line, so the two add up to the totals; `none` has no VAT,
 * whatever the line says. `money`: the discount is an amount, its share of the line taken off, never more than all of it.
 */
export function lineCalc(l: Pick<SavedLine, 'qty' | 'price' | 'disc' | 'vat'>, inc = false, mode: VatMode = '', money = false) {
  const qty = num(l.qty)
  const price = num(l.price)
  const vat = mode === 'none' ? 0 : l.vat === null || l.vat === undefined || l.vat === '' ? DEFAULT_VAT : Number(l.vat)
  const gross = qty * price
  const share = money ? (gross > 0 ? Math.min(1, num(l.disc) / gross) : 0) : num(l.disc) / 100
  if (inc && mode !== 'none') {
    const total = r2(gross * (1 - share))
    const tax = r2((total * vat) / (100 + vat))
    return { qty, vat, net: r2(total - tax), tax, total }
  }
  if (mode === 'beside') {
    const net = r2(gross * (1 - share))
    const tax = r2((net * vat) / 100)
    return { qty, vat, net, tax, total: r2(net + tax) }
  }
  const net = gross * (1 - share)
  const tax = (net * vat) / 100
  return { qty, vat, net, tax, total: net + tax }
}

/** A document's totals from its lines, rounded as the server rounds them. */
export function linesTotals(lines: Pick<SavedLine, 'qty' | 'price' | 'disc' | 'vat'>[], inc = false, mode: VatMode = '', money = false) {
  const t = lines.reduce<{ qty: number; net: number; tax: number; total: number }>((t, l) => {
    const c = lineCalc(l, inc, mode, money)
    return { qty: t.qty + c.qty, net: t.net + c.net, tax: t.tax + c.tax, total: t.total + c.total }
  }, { qty: 0, net: 0, tax: 0, total: 0 })
  return { qty: t.qty, net: r2(t.net), tax: r2(t.tax), total: r2(t.total) }
}

/** "1 line · 2 units", "3 lines · 1 unit": each count with its own singular or plural (and in Swahili). */
type Translate = (key: string, named: Record<string, unknown>, plural?: number) => string
export function linesSummary(t: Translate, lines: number, units: number): string {
  return t('phone.lines.summary', { lines: t('phone.lines.lineCount', { n: lines }, lines), units: t('phone.lines.unitCount', { n: formatQuantity(units) }, units) })
}

/**
 * The top of a document's record page (RecordPage's `top`): its total, large. The record's own once the server has worked it
 * out, else from its lines (made on the phone). Nothing while it is being read. `vat` is the document's (DocVat; `true`
 * alone is prices including VAT).
 */
export function documentTop(t: (key: string) => string, record: { total?: unknown; lines?: SavedLine[] | null } | null | undefined, vat: DocVat | boolean = false): { label: string; amount: string } | undefined {
  if (!record) return undefined
  const own = record.total !== null && record.total !== undefined && record.total !== ''
  const { inc, mode, money } = vatOf(vat)
  return { label: t(mode ? 'phone.lines.total' : 'phone.lines.totalIncl'), amount: formatAmount(own ? record.total : linesTotals(record.lines ?? [], inc, mode, money).total, 2) }
}
