<script setup lang="ts" generic="T extends DataRow">
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'
import { useI18n } from 'vue-i18n'
import type { DataColumn, DataRow } from '@/components/app/data-table/types'

/**
 * Table · Card list (ListPage pattern). Below 640px rows are always a compact card list; from 640px the
 * `layout` chosen by the toolbar toggle applies. The whole row opens (emits `open`); the #actions menu sits above
 * the stretched link (relative z-10). First load with no rows shows a spinner; a refetch keeps rows, dimmed.
 * Wide tables scroll inside their own card, never the page.
 */
const props = withDefaults(
  defineProps<{
    rows: T[]
    columns: DataColumn[]
    loading?: boolean
    layout?: 'table' | 'cards'
    rowKey?: string | ((row: T) => string | number)
    minWidth?: string
    rowLabel?: (row: T) => string
    class?: string
  }>(),
  { loading: false, layout: 'table', rowKey: 'id', minWidth: undefined },
)
const emit = defineEmits<{ open: [row: T] }>()
defineSlots<{
  actions?: (p: { row: T }) => unknown
  card?: (p: { row: T }) => unknown
  empty?: () => unknown
  [cell: `cell-${string}`]: ((p: { row: T; value: unknown }) => unknown) | undefined
}>()

const { t } = useI18n()
const keyOf = (row: T, i: number): string | number => (typeof props.rowKey === 'function' ? props.rowKey(row) : (row[props.rowKey] ?? i))
const show = (v: unknown) => (v === null || v === undefined || v === '' ? '–' : String(v))
const openLabel = (row: T) => (props.rowLabel ? props.rowLabel(row) : show(row[props.columns[0]?.key ?? '']))
const metaCols = () => props.columns.slice(1).filter((c) => !c.hideInCard)
</script>

<template>
  <div v-if="loading && !rows.length" class="grid place-items-center py-16" role="status" :aria-label="t('dataTable.loading')"><Icon name="LoaderCircle" :size="22" class="animate-spin text-muted-foreground" /></div>
  <div v-else-if="rows.length" :class="cn('overflow-hidden rounded-xl border bg-card shadow-sm transition-opacity', loading && 'pointer-events-none opacity-60', $props.class)" :aria-busy="loading">
    <div v-if="layout === 'table'" class="relative hidden overflow-x-auto sm:block">
      <table class="w-full text-sm" :style="minWidth ? { minWidth } : undefined">
        <thead>
          <tr class="border-b text-left text-xs text-muted-foreground">
            <th v-for="(c, ci) in columns" :key="c.key" :class="['py-2.5 font-medium', ci === 0 ? 'px-4' : 'px-3', c.align === 'right' && 'text-right', c.class]">{{ c.label }}</th>
            <th v-if="$slots.actions" class="w-10"><span class="sr-only">{{ t('dataTable.actions') }}</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, i) in rows" :key="keyOf(row, i)" class="cursor-pointer border-b last:border-0 hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-none" tabindex="0" :aria-label="t('dataTable.open', { name: openLabel(row) })" @click="emit('open', row)" @keydown.enter.self.prevent="emit('open', row)">
            <td v-for="(c, ci) in columns" :key="c.key" :class="['py-2.5', ci === 0 ? 'px-4' : 'px-3', c.align === 'right' && 'tnum text-right', c.class]"><slot :name="`cell-${c.key}`" :row="row" :value="row[c.key]">{{ show(row[c.key]) }}</slot></td>
            <td v-if="$slots.actions" class="px-2" @click.stop @keydown.stop><slot name="actions" :row="row" /></td>
          </tr>
        </tbody>
      </table>
    </div>
    <ul :class="['divide-y', layout === 'table' && 'sm:hidden']">
      <li v-for="(row, i) in rows" :key="keyOf(row, i)" class="relative flex min-h-14 items-center gap-2 px-3 py-2.5">
        <button type="button" class="min-w-0 flex-1 text-left after:absolute after:inset-0 after:content-[''] focus-visible:outline-none" @click="emit('open', row)">
          <slot name="card" :row="row">
            <p class="truncate text-sm font-medium"><slot :name="`cell-${columns[0]?.key}`" :row="row" :value="row[columns[0]?.key ?? '']">{{ show(row[columns[0]?.key ?? '']) }}</slot></p>
            <p v-if="metaCols().length" class="tnum truncate text-xs text-muted-foreground"><template v-for="(c, ci) in metaCols()" :key="c.key"><template v-if="ci"> · </template>{{ show(row[c.key]) }}</template></p>
          </slot>
        </button>
        <div v-if="$slots.actions" class="relative z-10"><slot name="actions" :row="row" /></div>
      </li>
    </ul>
  </div>
  <slot v-else name="empty" />
</template>
