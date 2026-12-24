import type { SelectOption } from '@/app/composables/useSelectLabels'

/** Picker state that ApiSelect shares with its panel (desktop popover and phone sheet). */
export interface ApiSelectPanelState {
  q: string
  pinned: SelectOption[]
  loading: boolean
  more: boolean
  failed: boolean
  hasMore: boolean
  hi: number
}
