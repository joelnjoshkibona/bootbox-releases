import { intl } from '@/app/i18n'
import { computed, type ComputedRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { noValue, opKey, optionsOf } from '@/components/app/list-toolbar/operators'
import type { FilterField, FilterScalar, ListController } from '@/components/app/list-toolbar/types'

export interface FilterChip {
  key: string
  text: string
}

/**
 * One removable chip per applied filter ("Status is any of Live, Draft", "Location is any of Shop and below"),
 * shared by ListToolbar and ListCard. A scoped list's parent filter is never in `list.filters`, so it has no chip.
 */
export function useFilterChips(list: () => ListController): ComputedRef<FilterChip[]> {
  const { t, locale } = useI18n()
  const fmtDay = (iso: FilterScalar) => {
    const d = new Date(`${iso}T12:00:00`)
    return Number.isNaN(d.getTime()) ? String(iso) : d.toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' })
  }
  function valueLabel(fd: FilterField, v: FilterScalar): string {
    if (fd.type === 'select_paginated') return list().labelFor?.(fd, v) ?? fd.labels?.[String(v)] ?? String(v)
    return optionsOf(fd).find((o) => o.value === v)?.label ?? String(v)
  }
  return computed(() =>
    Object.entries(list().filters.value).map(([key, f]) => {
      const fd = list().fields.value.find((x) => x.key === key) ?? { key, label: key, type: 'text' as const }
      let val = ''
      if (noValue(f.operator)) val = ''
      else if (f.operator === 'between' && Array.isArray(f.value)) val = f.value.map((v) => (fd.type === 'date' ? fmtDay(v) : String(v))).join(' – ')
      else if (Array.isArray(f.value)) val = f.value.map((v) => valueLabel(fd, v)).join(', ') + (fd.type === 'select_paginated' && fd.module?.toLowerCase() === 'locations' && f.below ? ` ${t('listToolbar.andBelow')}` : '')
      else if (fd.type === 'date') val = fmtDay(f.value)
      else if (fd.type === 'boolean') val = f.value === 'yes' ? t('listToolbar.yes') : t('listToolbar.no')
      else val = `"${f.value}"`
      return { key, text: [fd.label, t(opKey(fd.type, f.operator)), val].filter(Boolean).join(' ') }
    }),
  )
}
