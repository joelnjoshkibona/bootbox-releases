export interface DataColumn {
  /** Row field shown by default; the `cell-<key>` slot overrides the cell. */
  key: string
  label: string
  /** Numbers are right-aligned with tabular figures. */
  align?: 'left' | 'right'
  /** Extra classes for the header and cells (width, hidden-below-lg…). */
  class?: string
  /** Left out of the phone card's meta line. */
  hideInCard?: boolean
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any -- rows are module records of any shape
export type DataRow = Record<string, any>
