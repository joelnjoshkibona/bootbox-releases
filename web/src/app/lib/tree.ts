// eslint-disable-next-line @typescript-eslint/no-explicit-any -- rows are module records of any shape
export type TreeRow = Record<string, any>
export type TreeKey = string | number

export interface TreeIndex<T> {
  byKey: Map<TreeKey, T>
  children: Map<TreeKey, T[]>
  /** Ancestors-first parent per key (undefined for roots). */
  parentOf: Map<TreeKey, TreeKey | undefined>
  roots: TreeKey[]
  /** Keys that have at least one child. */
  parents: TreeKey[]
  keyOf: (row: T) => TreeKey
}

export interface TreeNode<T> {
  key: TreeKey
  row: T
  depth: number
  kids: number
  /** True for an ancestor that only shows because a descendant matches (filtering mode). */
  dim: boolean
}

/** Index flat `id` / `parent_id` rows. A row whose parent is missing from the list is a root; cycles are cut. */
export function buildTree<T extends TreeRow>(rows: readonly T[], idKey = 'id', parentKey = 'parent_id'): TreeIndex<T> {
  const keyOf = (r: T) => r[idKey] as TreeKey
  const byKey = new Map<TreeKey, T>(rows.map((r) => [keyOf(r), r]))
  const children = new Map<TreeKey, T[]>()
  const parentOf = new Map<TreeKey, TreeKey | undefined>()
  const roots: TreeKey[] = []
  for (const r of rows) {
    const k = keyOf(r)
    const p = r[parentKey] as TreeKey | null | undefined
    if (p !== null && p !== undefined && p !== k && byKey.has(p)) {
      parentOf.set(k, p)
      const list = children.get(p) ?? []
      list.push(r)
      children.set(p, list)
    } else {
      parentOf.set(k, undefined)
      roots.push(k)
    }
  }
  return { byKey, children, parentOf, roots, parents: [...children.keys()], keyOf }
}

export const ancestorsOf = <T>(tree: TreeIndex<T>, key: TreeKey): TreeKey[] => {
  const out: TreeKey[] = []
  const seen = new Set<TreeKey>([key])
  for (let p = tree.parentOf.get(key); p !== undefined && !seen.has(p); p = tree.parentOf.get(p)) {
    out.push(p)
    seen.add(p)
  }
  return out
}

/**
 * Depth-first visible rows. Normally a row shows when all its ancestors are in `open`. In `filtering` mode only matches
 * and their ancestors show, every branch counts as open, and non-matching ancestors are `dim`.
 */
export function flattenTree<T>(tree: TreeIndex<T>, opts: { open: ReadonlySet<TreeKey>; filtering?: boolean; isMatch: (row: T) => boolean }): TreeNode<T>[] {
  const matched = new Set<TreeKey>()
  const keep = new Set<TreeKey>()
  if (opts.filtering) {
    for (const [k, row] of tree.byKey) {
      if (!opts.isMatch(row)) continue
      matched.add(k)
      keep.add(k)
      ancestorsOf(tree, k).forEach((a) => keep.add(a))
    }
  }
  const out: TreeNode<T>[] = []
  const walk = (key: TreeKey, depth: number) => {
    if (opts.filtering && !keep.has(key)) return
    const row = tree.byKey.get(key) as T
    const kids = (tree.children.get(key) ?? []).filter((c) => !opts.filtering || keep.has(tree.keyOf(c)))
    out.push({ key, row, depth, kids: kids.length, dim: !!opts.filtering && !matched.has(key) })
    if (opts.filtering || opts.open.has(key)) kids.forEach((c) => walk(tree.keyOf(c), depth + 1))
  }
  tree.roots.forEach((r) => walk(r, 0))
  return out
}
