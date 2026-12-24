/*
 * Two-level reorder model behind SortableTree (prototype MenusPage). Items are a flat list: top-level rows have
 * parent_id null; children point at a top-level row. Parents reorder among the top level; children reorder within
 * their parent and move across parents and groups. A top-level row never becomes a child and a child never becomes
 * top-level by dragging (that is the gear popup's job). Every function returns a new list.
 */
export type SortKey = string | number

export interface SortableItem {
  id: SortKey
  parent_id: SortKey | null
  /** Heading a child sits under inside its parent (panel groups). */
  group_label?: string | null
  // eslint-disable-next-line @typescript-eslint/no-explicit-any -- items carry module fields (title, icon, permission…)
  [key: string]: any
}

export interface SortOrderEntry {
  id: SortKey
  parent_id: SortKey | null
  /** Index among its siblings (top level, or inside the parent). */
  position: number
  group_label?: string | null
}

export interface MoveTarget {
  parent_id: SortKey | null
  /** Index in the target list once the moved row has been taken out of it. */
  index: number
  /** Group heading to adopt; when omitted a child keeps its own, or takes its new neighbor's after changing parent. */
  group?: string | null
}

const clamp = (n: number, lo: number, hi: number) => Math.max(lo, Math.min(hi, n))

/** Parents first, each followed by its children in list order; children of a missing parent become top-level. */
export function normalize<T extends SortableItem>(items: readonly T[]): T[] {
  const ids = new Set(items.map((i) => i.id))
  const isTop = (i: T) => i.parent_id == null || !ids.has(i.parent_id)
  const tops = items.filter(isTop).map((i) => (i.parent_id == null ? i : { ...i, parent_id: null }))
  return tops.flatMap((p) => [p, ...items.filter((c) => !isTop(c) && c.parent_id === p.id)])
}

export const topLevel = <T extends SortableItem>(items: readonly T[]): T[] => items.filter((i) => i.parent_id == null)
export const childrenOf = <T extends SortableItem>(items: readonly T[], id: SortKey): T[] => items.filter((i) => i.parent_id === id)

export function orderOf(items: readonly SortableItem[]): SortOrderEntry[] {
  const n = new Map<SortKey | null, number>()
  return items.map((i) => {
    const position = n.get(i.parent_id) ?? 0
    n.set(i.parent_id, position + 1)
    const entry: SortOrderEntry = { id: i.id, parent_id: i.parent_id, position }
    if (i.group_label !== undefined) entry.group_label = i.group_label
    return entry
  })
}

export function sameOrder(a: readonly SortableItem[], b: readonly SortableItem[]): boolean {
  return a.length === b.length && a.every((x, i) => x.id === b[i].id && x.parent_id === b[i].parent_id && (x.group_label ?? null) === (b[i].group_label ?? null))
}

export function moveItem<T extends SortableItem>(list: readonly T[], id: SortKey, to: MoveTarget): T[] {
  const items = normalize(list)
  const item = items.find((i) => i.id === id)
  if (!item) return items
  const top = item.parent_id == null
  if (top !== (to.parent_id == null) || to.parent_id === id) return items
  if (top) {
    const tops = topLevel(items).filter((i) => i.id !== id)
    tops.splice(clamp(to.index, 0, tops.length), 0, item)
    return tops.flatMap((p) => [p, ...childrenOf(items, p.id)])
  }
  if (!items.some((i) => i.id === to.parent_id && i.parent_id == null)) return items
  const kids = childrenOf(items, to.parent_id as SortKey).filter((i) => i.id !== id)
  const at = clamp(to.index, 0, kids.length)
  const changed = item.parent_id !== to.parent_id
  const neighbor = kids[at - 1] ?? kids[at]
  const group = to.group !== undefined ? to.group : changed && neighbor ? (neighbor.group_label ?? null) : item.group_label
  const moved = { ...item, parent_id: to.parent_id, ...(group !== undefined ? { group_label: group } : {}) } as T
  kids.splice(at, 0, moved)
  return topLevel(items).flatMap((p) => [p, ...(p.id === to.parent_id ? kids : childrenOf(items, p.id).filter((i) => i.id !== id))])
}

/**
 * One keyboard step. A top-level row swaps with its neighbor; a child moves within its parent and, at either end,
 * crosses into the previous / next parent that `canHaveChildren`. Returns the same list at the edges.
 */
export function stepItem<T extends SortableItem>(list: readonly T[], id: SortKey, dir: -1 | 1, canHaveChildren: (item: T) => boolean = () => true): T[] {
  const items = normalize(list)
  const item = items.find((i) => i.id === id)
  if (!item) return items
  if (item.parent_id == null) {
    const at = topLevel(items).findIndex((i) => i.id === id)
    return moveItem(items, id, { parent_id: null, index: at + dir })
  }
  const sibs = childrenOf(items, item.parent_id)
  const at = sibs.findIndex((i) => i.id === id)
  const next = sibs[at + dir]
  if (next) return moveItem(items, id, { parent_id: item.parent_id, index: at + dir, group: next.group_label })
  const tops = topLevel(items)
  const pi = tops.findIndex((i) => i.id === item.parent_id)
  for (let j = pi + dir; j >= 0 && j < tops.length; j += dir) {
    if (!canHaveChildren(tops[j])) continue
    const kids = childrenOf(items, tops[j].id)
    const edge = dir === -1 ? kids[kids.length - 1] : kids[0]
    return moveItem(items, id, { parent_id: tops[j].id, index: dir === -1 ? kids.length : 0, group: edge ? edge.group_label : undefined })
  }
  return items
}
