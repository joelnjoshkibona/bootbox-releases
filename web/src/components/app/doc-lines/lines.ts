import { formatAmount } from '@/app/lib/numbers'
/*
 * the maths of a document's lines, as pure functions so they are tested without a browser. The server recomputes on
 * save and its numbers win (a difference is a 409); these show the user what they are about to save.
 */

/** sale: prices out, discount, VAT · purchase: cost prices, VAT, no discount · stock: quantities only, no money. */
export type DocKind = 'sale' | 'purchase' | 'stock'

/** A picked quantity from one lot. */
export interface LotPick {
  lot: string
  qty: number
}

/** One line of a document (the client keeps an `id` for a new line until the server gives it a uuid). */
export interface DocLine {
  id: string
  item: string | number
  qty: number | string
  price?: number | string
  /** Where the price came from (a price list's name). */
  list?: string
  /** A percent, or an amount of money with `discAmount`. */
  disc?: number | string
  /** The discount is an amount of money, from 0 to the line's own amount. */
  discAmount?: boolean
  /** The unit it was counted in, when the document offers several. */
  unit?: string
  vat?: number | string | null
  lots?: LotPick[]
  /** The product's own fields (`lineFields`). */
  [own: string]: unknown
}

/** The product's own fields on a line, drawn in DocLines' slots `line-top`, `line-bottom` and `line-view`. */
export interface LineFields {
  /** What the fields start from: a picked item, or the line being edited. */
  from(item: DocLine['item'], line: DocLine | null): Record<string, unknown>
  /** Which item the line is once they are filled. */
  key(item: DocLine['item'], x: Record<string, unknown>): DocLine['item']
  /** What the line keeps of them. */
  vals(x: Record<string, unknown>): Record<string, unknown>
  /** Two lines that may not both be on the document; `taken` says so. */
  same(a: DocLine['item'], b: DocLine['item']): boolean
  taken?: string
}

/** The product's own words in the line form. */
export interface LineWords {
  title?: string
  price?: string
  discount?: string
  unit?: string
  back?: string
  add?: string
  save?: string
  added?: string
  updated?: string
  tooMany?: (max: number) => string
}

/** A lot the line may take from: oldest first by `at` (received). */
export interface Lot {
  id: string
  code: string
  qty: number
  at: string
}

export interface LineItem {
  name: string
  sku?: string
  unit?: string
  /** The unit for any quantity but 1 ('1 month', '12 months'). */
  units?: string
  /** What the user chose it by, above the line form's fields when it was picked from the product's list: ['Expires', '3 Mar 2027']. */
  facts?: [string, string | number][]
}

export interface LinePrice {
  price: number
  list?: string
}

/** A hint under the item (ordered 4 · 1 collected); a quantity over `max` is an error on the line. */
export interface LineLimit {
  max?: number | null
  label: string
}

export const DEFAULT_VAT = 18

/** How VAT shows: '' (as the prices say) · beside: each line's amount before VAT, its own VAT beside it · none: the business charges none. */
export type VatMode = '' | 'beside' | 'none'

const n = (v: unknown) => {
  const x = typeof v === 'number' ? v : Number.parseFloat(String(v ?? ''))
  return Number.isFinite(x) ? x : 0
}

export interface LineCalc {
  qty: number
  price: number
  /** The unit price before VAT: the price itself, or (prices including VAT) price × 100 / (100 + rate), for display only. */
  unitNet: number
  /** The discount as money (incl. VAT when prices include VAT). */
  disc: number
  /** The line before VAT. */
  net: number
  tax: number
  total: number
}

/** To the currency's minor unit (2 decimals), half away from zero. */
export const r2 = (v: number) => (Math.sign(v) * Math.round(Math.abs(v) * 100 + 1e-9)) / 100

/**
 * One line. Prices before VAT (the default): quantity × price, less its discount %, plus VAT % on the net. Prices including
 * VAT (`inc`): the line total is quantity × price less the discount, rounded; VAT is taken out of it
 * (total × rate / (100 + rate)), rounded; the net is total − VAT, so net + VAT is always the total. A line without a VAT
 * rate takes DEFAULT_VAT. `beside` (prices before VAT) rounds the net and its VAT per line, so the two columns add up to the
 * totals; `none` has no VAT whatever the line says. A discount with `discAmount` is money, not a percent. The server works them out the same way (LineMaths).
 */
export function lineCalc(l: Pick<DocLine, 'qty' | 'price' | 'disc' | 'discAmount' | 'vat'>, inc = false, mode: VatMode = ''): LineCalc {
  const qty = n(l.qty)
  const price = n(l.price)
  const vat = mode === 'none' ? 0 : l.vat === null || l.vat === undefined || l.vat === '' ? DEFAULT_VAT : n(l.vat)
  const gross = qty * price
  // an amount of money is its share of the line, never more than all of it
  const share = l.discAmount ? (gross > 0 ? Math.min(1, n(l.disc) / gross) : 0) : n(l.disc) / 100
  if (inc && mode !== 'none') {
    const total = r2(gross * (1 - share))
    const tax = r2((total * vat) / (100 + vat))
    return { qty, price, unitNet: r2((price * 100) / (100 + vat)), disc: r2(gross - total), net: r2(total - tax), tax, total }
  }
  if (mode === 'beside') {
    const net = r2(gross * (1 - share))
    const tax = r2((net * vat) / 100)
    return { qty, price, unitNet: price, disc: r2(gross - net), net, tax, total: r2(net + tax) }
  }
  const net = gross * (1 - share)
  const tax = (net * vat) / 100
  return { qty, price, unitNet: price, disc: gross - net, net, tax, total: net + tax }
}

export interface LineTotals {
  lines: number
  qty: number
  disc: number
  net: number
  tax: number
  total: number
}

/** The document's totals: each the sum of its lines' figures (`inc` as lineCalc). */
export function linesTotals(lines: DocLine[], inc = false, mode: VatMode = ''): LineTotals {
  const t = lines.reduce<LineTotals>(
    (t, l) => {
      const c = lineCalc(l, inc, mode)
      t.lines += 1
      t.qty += c.qty
      t.disc += c.disc
      t.net += c.net
      t.tax += c.tax
      t.total += c.total
      return t
    },
    { lines: 0, qty: 0, disc: 0, net: 0, tax: 0, total: 0 },
  )
  // Always rounded, as the server's totals are: fractions of a cent kept here made the page and the saved document differ.
  for (const k of ['disc', 'net', 'tax', 'total'] as const) t[k] = r2(t[k])
  return t
}

export const lotsPicked = (l: Pick<DocLine, 'lots'>) => (l.lots ?? []).reduce((a, x) => a + n(x.qty), 0)

/** ok: picked exactly the quantity · short: less · over: more. Stock actions refuse a line that is not ok. */
export function lotState(l: Pick<DocLine, 'qty' | 'lots'>): 'ok' | 'short' | 'over' {
  const got = lotsPicked(l)
  const need = n(l.qty)
  if (got === need && need > 0) return 'ok'
  return got > need ? 'over' : 'short'
}

/** Oldest first (FIFO): fills `need` from the lots received earliest. */
export function fifoLots(lots: Lot[], need: number | string): LotPick[] {
  let left = n(need)
  const out: LotPick[] = []
  for (const x of [...lots].sort((a, b) => (a.at > b.at ? 1 : a.at < b.at ? -1 : 0))) {
    if (left <= 0) break
    const q = Math.min(left, x.qty)
    if (q > 0) {
      out.push({ lot: x.id, qty: q })
      left -= q
    }
  }
  return out
}

/**
 * An amount to the cent, as everywhere else: a whole one without decimals (1,500), any other with two (1,500.50), so the
 * lines add up to the total on the page. The document's currency goes beside it, never inside.
 */
export const money = (v: number) => formatAmount(r2(v || 0) || 0, 2)
