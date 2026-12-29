<script setup lang="ts" generic="T">
import { computed, inject, onBeforeUnmount, useSlots } from 'vue'
import ListCards from '@/components/app/list-card/ListCards.vue'
import ListTable from '@/components/app/list-card/ListTable.vue'
import type { ListColumn, ListRowsProps } from '@/components/app/list-card/types'
import { chosenColumns, LIST_CARD, useListColumns, useListView } from '@/components/app/list-card/views'

/*
 * The rows of a ListCard, in the view the user chose: full table, fit table or cards. The module declares its columns
 * once; search, filters, sort, batch mode and the row actions are the same in every view. The switch and the Columns
 * button sit in the card's toolbar (ListViewSwitch). The whole row opens the record; the name is its link for the
 * keyboard and for screen readers. Nothing is cut.
 */
const props = withDefaults(defineProps<Omit<ListRowsProps<T>, 'rowKey'> & { rowKey?: ListRowsProps<T>['rowKey'] }>(), {
  list: undefined,
  rowKey: (r: T) => (r as { id?: string | number }).id ?? '',
  baseMeta: undefined,
  metaLabel: '',
  empty: '',
  clickable: true,
  rowClass: undefined,
})
const emit = defineEmits<{ open: [row: T] }>()
defineSlots<{
  icon?: (p: { row: T }) => unknown
  actions?: (p: { row: T }) => unknown
  /** The module's own card in the cards view. */
  card?: (p: { row: T }) => unknown
  /** `folded`: under the row or on a card, where the column's label is beside it. */
  [cell: `cell-${string}`]: ((p: { row: T; folded?: boolean }) => unknown) | undefined
}>()

/** The module's slots, passed on by name: a view draws the ones it knows. */
const slots = useSlots()
const passed = computed(() => Object.keys(slots) as 'icon'[])
const { view } = useListView(() => props.list)
const { choice, compact } = useListColumns(() => props.list)
const columns = computed(() => chosenColumns(props.columns, choice.value))

const card = inject(LIST_CARD, null)
if (card) {
  const mine = () => props.columns as ListColumn[]
  card.columns.value = mine
  onBeforeUnmount(() => {
    if (card.columns.value === mine) card.columns.value = null
  })
}
</script>

<template>
  <ListCards v-if="view === 'cards'" v-bind="props" :columns="columns" @open="emit('open', $event)">
    <template v-for="slot in passed" #[slot]="s"><slot :name="slot" v-bind="s" /></template>
  </ListCards>
  <ListTable v-else :key="view" v-bind="props" :columns="columns" :fit="view === 'fit'" :compact="compact" @open="emit('open', $event)">
    <template v-for="slot in passed" #[slot]="s"><slot :name="slot" v-bind="s" /></template>
  </ListTable>
</template>
