import type { ListFooterController } from '@/components/app/list-footer'
import type { ListController } from '@/components/app/list-toolbar/types'
import type { BatchController } from '@/components/app/list-card/useBatch'
import type { Ref } from 'vue'

export type ListBadgeVariant = 'default' | 'secondary' | 'outline' | 'destructive' | 'warning' | 'success'

/** How a user looks at a list: every column (scrolls inside the card), the columns that fit, or a card per record. */
export type ListView = 'full' | 'fit' | 'cards'

/**
 * One column of a ListRows list. The module declares its columns once, for all three views; their widths are measured.
 * - exactly one `identity` (the name) and at most one `hero` (a number at the right): both always show;
 * - every other column has a `priority` (2 and up): the highest number goes behind "+N more" first, and the lowest
 *   ones are a card's first lines;
 * - `status`: a badge; on a card at the right of the name, or at the left across from the number;
 * - `flag`: a notice few rows have. Never a column, never hidden: a badge beside the name in every view.
 * Each user shows, hides and orders the columns for themselves, so a value the work depends on is a flag or in the name.
 */
export interface ListColumn<T = any> { // eslint-disable-line @typescript-eslint/no-explicit-any -- rows are any record shape
  key: string
  /** The header, and the value's label under the row and on a card. */
  label: string
  identity?: boolean
  hero?: boolean
  status?: boolean
  flag?: boolean
  /** 1 for identity / hero; 2 and up for the rest. */
  priority: number
  /** A short code drawn as a badge, on a card beside the name. One that reads only under its header ("On") is not. */
  fold?: 'badge'
  /** A list.sorts value: the header sorts by it. */
  sort?: string
  /** The column's plain text; its `#cell-<key>` slot, when there is one, is drawn instead. */
  text: (row: T) => string | number | null | undefined
  /** Badge tone for badge, flag and status columns. */
  variant?: (row: T) => ListBadgeVariant
  mono?: boolean
  /** A number: right-aligned, tabular. */
  right?: boolean
  muted?: boolean
  /** Tree lists: left indent of the name in px. */
  indent?: (row: T) => number
}

/** What ListRows takes, and passes on to the view the user chose. */
export interface ListRowsProps<T> {
  columns: ListColumn<T>[]
  rows: T[]
  list?: ListController & { batch?: BatchController }
  rowKey: (row: T) => string | number
  /** The line under the name (an email, a description); in compact rows and on a phone's tables it is a column, labeled `metaLabel`. */
  baseMeta?: (row: T) => string
  metaLabel?: string
  /** Empty-state line when the default empty text does not fit. */
  empty?: string
  /** false for lists with no record page: the name is no link. */
  clickable?: boolean
  rowClass?: (row: T) => string | string[] | Record<string, boolean> | undefined
}

/** What ListCard reads: a list controller (useListQuery or useClientList), plus pagination when it is a server list. */
export type ListCardList = ListController & Partial<ListFooterController> & { firstLoad?: Readonly<Ref<boolean>>; batch?: BatchController }

/** One quick tab: a status pill with an optional count (counted within the scope). */
export interface QuickTab {
  value: string
  label: string
  count?: number | null
}
