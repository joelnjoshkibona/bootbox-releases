import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { onMounted, reactive } from 'vue'
import type { DocLine, LineItem, LinePrice } from '@/components/app/doc-lines/lines'

/**
 * a document's lines as the API keeps them (BaseService::saveDocumentLines) and as DocLines edits them. A saved
 * line's client id is its uuid; a new one's is made here and sent as `id`, so a 422 lands on it.
 */
export interface ApiLine {
  uuid?: string
  item_id: number | string
  qty: number | string
  price?: number | string | null
  disc?: number | string | null
  vat?: number | string | null
  /** The item as the document's view loads it (lines.item). */
  item?: { id: number | string; name?: string; [key: string]: unknown } | null
  [column: string]: unknown
}

/** What a document's lines hold beyond the platform's own columns: its discount is money (`discountAmount`), and its own columns (`unit`, `batch_id`). */
export interface LineShape {
  discountAmount?: boolean
  columns?: readonly string[]
}

/** The lines the record came with, for DocLines (a saved line keeps its uuid as its id). */
export function toDocLines(rows: readonly ApiLine[] | null | undefined, shape: LineShape = {}): DocLine[] {
  return (rows ?? []).map((r) => ({
    id: String(r.uuid ?? cryptoId()),
    item: r.item_id,
    qty: r.qty,
    price: r.price ?? undefined,
    disc: r.disc ?? undefined,
    vat: r.vat ?? null,
    ...(shape.discountAmount ? { discAmount: true } : {}),
    ...Object.fromEntries((shape.columns ?? []).map((c) => [c, r[c] ?? undefined])),
  }))
}

/** The lines to send: `uuid` for the saved ones (`saved` holds their ids), `id` for every one. */
export function fromDocLines(lines: readonly DocLine[], saved: ReadonlySet<string>, shape: LineShape = {}): Record<string, unknown>[] {
  return lines.map((l) => ({
    id: l.id,
    ...(saved.has(l.id) ? { uuid: l.id } : {}),
    item_id: Number(l.item),
    qty: Number(l.qty),
    ...(l.price !== undefined && l.price !== '' ? { price: Number(l.price) } : {}),
    disc: l.disc === undefined || l.disc === '' ? 0 : Number(l.disc),
    vat: l.vat === undefined || l.vat === null || l.vat === '' ? null : Number(l.vat),
    ...Object.fromEntries((shape.columns ?? []).map((c) => [c, l[c] === undefined || l[c] === '' ? null : l[c]])),
  }))
}

/** The ids of the lines the record came with (sent back as their uuid). */
export const savedLineIds = (rows: readonly ApiLine[] | null | undefined): Set<string> => new Set((rows ?? []).map((r) => String(r.uuid ?? '')).filter(Boolean))

/** The API's line errors (`lines.{id}.qty`) as DocLines shows them: one message per line, by its id. */
export function docLineErrors(errors: Record<string, unknown>): Record<string, string> {
  const out: Record<string, string> = {}
  for (const [key, value] of Object.entries(errors)) {
    const m = /^lines\.([^.]+)\.(.+)$/.exec(key)
    if (m && !(m[1] in out)) out[m[1]] = Array.isArray(value) ? String(value[0]) : String(value)
  }
  return out
}

/** A read-only list's item names, from the lines' own items (the document's view loads lines.item). */
export function itemsOf(rows: readonly ApiLine[] | null | undefined): (id: DocLine['item']) => LineItem {
  const names = new Map((rows ?? []).map((r) => [String(r.item_id), String(r.item?.name ?? r.item_id)]))
  return (id) => ({ name: names.get(String(id)) ?? String(id) })
}

/**
 * The item module's rows (its list, unpaginated: an item module of thousands opts out with $unpaginatedAllowed and
 * prices are then typed), for DocLines' itemOf and priceOf, which answer at once. `seed` adds the items a document's
 * lines came with, so their names show before the list arrives. `price` names the item's price column (none for a
 * stock document).
 */
export function useLineItems(o: { path: string; label?: string; price?: string | null }) {
  const label = o.label ?? 'name'
  const rows = reactive(new Map<string, Record<string, unknown>>())
  const remember = (r: Record<string, unknown> | null | undefined) => {
    if (r && r.id !== undefined && r.id !== null && !rows.has(String(r.id))) rows.set(String(r.id), r)
  }
  onMounted(async () => {
    try {
      const res = payload<{ data: Record<string, unknown>[] }>(await api(`/${o.path}/list?params[paginate]=false`))
      for (const r of res.data ?? []) rows.set(String(r.id), r)
    } catch {
      // the picker still works: names from the lines, prices typed by hand
    }
  })
  return {
    itemOf: (id: DocLine['item']): LineItem => {
      const r = rows.get(String(id))
      return { name: r ? String(r[label] ?? id) : String(id) }
    },
    priceOf: (id: DocLine['item']): LinePrice | null => {
      const v = o.price ? rows.get(String(id))?.[o.price] : undefined
      return v !== null && v !== undefined ? { price: Number(v) } : null
    },
    seed: (lines: readonly ApiLine[] | null | undefined) => {
      for (const line of lines ?? []) remember(line.item ?? null)
    },
  }
}

const cryptoId = (): string => (globalThis.crypto?.randomUUID?.() ?? `l${Math.random().toString(36).slice(2)}`)
