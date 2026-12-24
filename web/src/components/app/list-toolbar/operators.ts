import type { ActiveFilter, FilterField, FilterOperator, FilterOption, FilterScalar, FilterType, FilterValue, Filters } from '@/components/app/list-toolbar/types'

/* Operators per field type (mirrors the prototype's OPS). */
export const OPS: Record<FilterType, FilterOperator[]> = {
  text: ['contains', 'eq', 'neq', 'begins', 'ends', 'null', 'not_null'],
  number: ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'between', 'null', 'not_null'],
  date: ['eq', 'gt', 'lt', 'between', 'null', 'not_null'],
  select: ['in', 'nin', 'eq', 'neq', 'null', 'not_null'],
  select_paginated: ['in', 'nin', 'null', 'not_null'],
  boolean: ['eq'],
}

/** Simple mode: each type's natural operator. */
export const defaultOp = (type: FilterType): FilterOperator => (type === 'select' || type === 'select_paginated' ? 'in' : type === 'boolean' || type === 'date' || type === 'number' ? 'eq' : 'contains')
export const noValue = (op: FilterOperator) => op === 'null' || op === 'not_null'
export const emptyFor = (op: FilterOperator): FilterValue => (op === 'between' ? ['', ''] : op === 'in' || op === 'nin' ? [] : '')

/** i18n key of an operator's label; dates read "on / after / before". */
export function opKey(type: FilterType, op: FilterOperator): string {
  if (type === 'date' && (op === 'eq' || op === 'gt' || op === 'lt')) return `listToolbar.ops.date_${op}`
  return `listToolbar.ops.${op}`
}

export function optionsOf(field: FilterField): { value: FilterScalar; label: string }[] {
  return (field.options ?? []).map((o: FilterOption) => ({ value: (o.value ?? o.id) as FilterScalar, label: o.label ?? o.name ?? String(o.value ?? o.id) }))
}

/** A filter worth sending: no-value operators always; between with both ends; lists with items; scalars when not blank. */
export function isFilled(f: ActiveFilter): boolean {
  if (noValue(f.operator)) return true
  if (f.operator === 'between') return Array.isArray(f.value) && f.value.length === 2 && f.value.every((v) => v !== '' && v != null)
  if (Array.isArray(f.value)) return f.value.length > 0
  return f.value !== '' && f.value != null
}

/** A between with only one side filled blocks Apply. */
export function canApply(draft: Filters): boolean {
  return Object.values(draft).every((d) => d.operator !== 'between' || !Array.isArray(d.value) || !!d.value[0] === !!d.value[1])
}

/** Keeps only the filled filters of a dialog draft (what Apply commits). */
export function cleanFilters(draft: Filters): Filters {
  const out: Filters = {}
  for (const [k, d] of Object.entries(draft)) {
    if (!isFilled(d)) continue
    if (noValue(d.operator)) out[k] = { operator: d.operator, value: '' }
    else if (Array.isArray(d.value)) out[k] = { operator: d.operator, value: [...d.value], ...(d.below !== undefined && d.operator !== 'between' ? { below: d.below } : {}) }
    else out[k] = { operator: d.operator, value: d.value }
  }
  return out
}

/** Client-side match of one value against a filter (useClientList; the server does this for real lists). */
export function matchOne(v: unknown, f: ActiveFilter): boolean {
  const { operator: op, value } = f
  const empty = v === null || v === undefined || v === ''
  if (op === 'null') return empty
  if (op === 'not_null') return !empty
  if (empty) return false
  const num = typeof v === 'number'
  const s = String(v).toLowerCase()
  const q = String(value).toLowerCase()
  const cmp = (x: unknown) => (num ? Number(x) : String(x))
  switch (op) {
    case 'contains':
      return s.includes(q)
    case 'begins':
      return s.startsWith(q)
    case 'ends':
      return s.endsWith(q)
    case 'eq':
      return num ? v === Number(value) : s === q
    case 'neq':
      return num ? v !== Number(value) : s !== q
    case 'gt':
      return (v as number | string) > cmp(value)
    case 'gte':
      return (v as number | string) >= cmp(value)
    case 'lt':
      return (v as number | string) < cmp(value)
    case 'lte':
      return (v as number | string) <= cmp(value)
    case 'between':
      return Array.isArray(value) && (v as number | string) >= cmp(value[0]) && (v as number | string) <= cmp(value[1])
    case 'in':
      return Array.isArray(value) && value.includes(v as FilterScalar)
    case 'nin':
      return Array.isArray(value) && !value.includes(v as FilterScalar)
  }
  return true
}
