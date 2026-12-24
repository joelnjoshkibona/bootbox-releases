<script setup lang="ts" generic="T extends Record<string, any>">
import { Skeleton } from '@/components/app/states'
import { cn } from '@/app/lib/utils'
import { useI18n } from 'vue-i18n'

/**
 * Desktop card grid for lists (Media grid, Roles cards). Each card is a stretched link: the whole card opens
 * (emits `open`); the #actions menu sits above it (relative z-10) so it stays tappable. `columns` picks the responsive
 * column set. First load with no rows shows the #skeleton (default: pulsing cards); a refetch keeps cards, dimmed.
 */
const props = withDefaults(
  defineProps<{
    rows: T[]
    loading?: boolean
    columns?: 2 | 3 | 4 | 5
    rowKey?: string | ((row: T) => string | number)
    rowLabel?: (row: T) => string
    skeletonCount?: number
    /** No padding and clipped corners: for cards with a full-bleed accent bar (forms). */
    flush?: boolean
    /** Replaces the position of the #actions wrapper (default `right-1.5 top-1.5`). */
    actionsClass?: string
    class?: string
  }>(),
  { loading: false, columns: 3, rowKey: 'id', skeletonCount: 6 },
)
const emit = defineEmits<{ open: [row: T] }>()
defineSlots<{
  card(p: { row: T; index: number }): unknown
  actions?(p: { row: T; index: number }): unknown
  skeleton?(): unknown
  empty?(): unknown
}>()

const { t } = useI18n()
const COLS = { 2: 'grid-cols-1 sm:grid-cols-2', 3: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3', 4: 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4', 5: 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5' } as const
const keyOf = (row: T, i: number): string | number => (typeof props.rowKey === 'function' ? props.rowKey(row) : (row[props.rowKey] ?? i))
const label = (row: T) => (props.rowLabel ? props.rowLabel(row) : String(row.name ?? row.title ?? row.label ?? ''))
</script>

<template>
  <div v-if="loading && !rows.length" :class="cn('grid gap-3 [&>*]:min-w-0', COLS[columns], $props.class)" role="status" :aria-label="t('cardGrid.loading')">
    <slot name="skeleton"><div v-for="n in skeletonCount" :key="n" class="grid gap-2 rounded-xl border bg-card p-2 shadow-sm"><Skeleton class="h-24 rounded-lg" /><Skeleton class="mx-0.5 h-4 w-3/4" /><Skeleton class="mx-0.5 h-3 w-1/2" /></div></slot>
  </div>
  <div v-else-if="rows.length" :class="cn('grid gap-3 transition-opacity [&>*]:min-w-0', COLS[columns], loading && 'pointer-events-none opacity-60', $props.class)" :aria-busy="loading">
    <div v-for="(row, i) in rows" :key="keyOf(row, i)" :class="cn('kpi relative grid rounded-xl border bg-card text-left shadow-sm transition-shadow focus-within:ring-1 focus-within:ring-ring hover:shadow-md', flush ? 'overflow-hidden' : 'p-2')" :style="{ animationDelay: i * 30 + 'ms' }">
      <button type="button" class="grid min-w-0 gap-2 text-left after:absolute after:inset-0 after:rounded-xl after:content-[''] focus-visible:outline-none" :aria-label="t('cardGrid.open', { name: label(row) })" @click="emit('open', row)"><slot name="card" :row="row" :index="i" /></button>
      <div v-if="$slots.actions" :class="cn('absolute z-10', actionsClass ?? 'right-1.5 top-1.5')"><slot name="actions" :row="row" :index="i" /></div>
    </div>
  </div>
  <slot v-else name="empty" />
</template>
