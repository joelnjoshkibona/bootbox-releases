import type { ListFooterController } from '@/components/app/list-footer'
import type { ListController } from '@/components/app/list-toolbar/types'
import type { BatchController } from '@/components/app/list-card/useBatch'
import type { Ref } from 'vue'

export type ListBadgeVariant = 'default' | 'secondary' | 'outline' | 'destructive' | 'warning' | 'success'

/**
 * One column of a ListRows list (components_api.json "List rows"). The module declares its columns once; the
 * card folds them by its own width, so the same declaration gives the table, the partly folded row and the phone row.
 * - exactly one `identity` (name or number; never folds, keeps the smaller of half of the card and its longest name) and at most one `hero` (a number;
 *   never folds, right-aligned, tabular);
 * - every other column has a `priority` (2 and up: the highest number folds first) and a `fold` target:
 *   'badge' joins the title line, 'meta' (default) the meta line, then the "+N more" strip, 'more' straight to the
 *   "+N more" strip, labeled there (a yes/no, a code or a hash reads as noise bare on the meta line; contract 12);
 *   `metaLabel: true` puts the label before a number or a date on the meta line ("Due 15 Dec 2026"; contract 13);
 * - `status: true` folds right: a badge above the hero (or in its own right column when there is no hero).
 */
export interface ListColumn<T = any> { // eslint-disable-line @typescript-eslint/no-explicit-any -- rows are any record shape
  key: string
  label: string
  /** Header label when the card is tight. */
  short?: string
  identity?: boolean
  hero?: boolean
  status?: boolean
  /** 1 for identity / hero; 2 and up for the rest. The highest number folds first. */
  priority: number
  fold?: 'badge' | 'meta' | 'more'
  /** On the meta line the text reads with its label ("Due 15 Dec 2026"): a bare number or date can't be told from the next (contract 13). */
  metaLabel?: boolean
  /** Minimum width in px (identity 200, others 100 when left out). */
  min?: number
  /** A list.sorts value: the header sorts by it. */
  sort?: string
  /** The column's plain text: the cell, the folded badge / meta text and the "+N more" strip. */
  text: (row: T) => string | number | null | undefined
  /** Folded to the meta line, it joins the line whole wherever it falls in priority (every text in a list wraps, so nothing else is needed for it to show whole). */
  wrap?: boolean
  /** Its text where it folds to the title line or the meta line, with no header beside it ("Pending 3"); the cell and the strip keep `text`. */
  foldText?: (row: T) => string | number | null | undefined
  /** Where it folds, its `#cell-<key>` slot is drawn (with `folded: true`) instead of its text. Set it on a related record's link; a convention test checks. */
  foldSlot?: boolean
  /** Badge tone for badge and status columns. */
  variant?: (row: T) => ListBadgeVariant
  mono?: boolean
  /** Right-aligned tabular number (plain cells). */
  right?: boolean
  muted?: boolean
  /** Hero sub-label (one word), shown when not tight and no status sits above the hero. */
  sub?: string
  /** Tree lists: left indent of the identity cell in px. */
  indent?: (row: T) => number
}

/** What ListCard reads: a list controller (useListQuery or useClientList), plus pagination when it is a server list. */
export type ListCardList = ListController & Partial<ListFooterController> & { firstLoad?: Readonly<Ref<boolean>>; batch?: BatchController }

/** One quick tab: a status pill with an optional count (counted within the scope). */
export interface QuickTab {
  value: string
  label: string
  count?: number | null
}
