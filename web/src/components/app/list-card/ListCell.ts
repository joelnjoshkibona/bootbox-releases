import { h, type FunctionalComponent, type Slots, type VNodeChild } from 'vue'
import { Badge } from '@/components/ui/badge'
import type { ListColumn } from '@/components/app/list-card/types'
import { cellText } from '@/components/app/list-card/useListRows'

/** One value of a record, wherever a view shows it: the module's own `#cell-<key>` slot, a badge, or its text. */
export const ListCell: FunctionalComponent<{ c: ListColumn; row: unknown; slots: Slots; folded?: boolean }> = ({ c, row, slots, folded }): VNodeChild => {
  const own = slots[`cell-${c.key}`]
  if (own) return own({ row, folded: !!folded })
  const text = cellText(c, row)
  if (!text || !(c.status || c.fold === 'badge' || c.flag)) return text
  return h(Badge, { variant: c.variant ? c.variant(row) : c.status ? 'secondary' : 'outline', class: ['max-w-full !whitespace-normal break-words', c.mono && 'font-mono font-medium'] }, () => text)
}
ListCell.props = ['c', 'row', 'slots', 'folded']
