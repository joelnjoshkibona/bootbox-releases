<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import type { ListColumn } from '@/components/app/list-card/types'
import { LIST_VIEWS, orderColumns, useListColumns, useListView, type ViewedList } from '@/components/app/list-card/views'

/*
 * How a user looks at one list: the view (full table, fit table, cards), and their own columns: tick the ones to show, order them by dragging or with the arrows, and choose the
 * row height. Each change shows in the list at once. The name is first and always shown.
 */
const props = withDefaults(defineProps<{ open?: boolean; list: ViewedList; columns: ListColumn[] }>(), { open: false })
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()

const { view, setView } = useListView(() => props.list)
const { choice, compact, save, resetColumns } = useListColumns(() => props.list)
const rows = computed(() => orderColumns(props.columns.filter((c) => !c.flag), choice.value)) // a flag is no column: it always shows
const off = computed(() => choice.value.off ?? [])
const shown = (c: ListColumn) => !!c.identity || !off.value.includes(c.key)
const flip = (c: ListColumn) => !c.identity && save({ off: shown(c) ? [...off.value, c.key] : off.value.filter((k) => k !== c.key) })
function move(key: string, to: number) {
  const order = rows.value.filter((c) => !c.identity).map((c) => c.key)
  const from = order.indexOf(key)
  if (to < 0 || to >= order.length || to === from) return
  order.splice(to, 0, order.splice(from, 1)[0]!)
  save({ order })
}

/* one pointer drag for the mouse and the finger; the arrows do the same for the keyboard */
const listEl = ref<HTMLElement | null>(null)
const dragged = ref<string | null>(null)
function dragStart(e: PointerEvent, c: ListColumn) {
  dragged.value = c.key
  ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)
}
function dragOver(e: PointerEvent) {
  if (!dragged.value) return
  const i = [...(listEl.value?.querySelectorAll('li[data-col]') ?? [])].findIndex((li) => {
    const b = li.getBoundingClientRect()
    return e.clientY >= b.top && e.clientY <= b.bottom
  })
  if (i >= 0) move(dragged.value, i)
}
const heights = computed(() => [
  { compact: false, label: t('listCard.comfortable'), icon: 'Rows2' },
  { compact: true, label: t('listCard.compact'), icon: 'Rows4' },
])
</script>

<template>
  <AppDialog :open="open" kind="info" size="sm" :title="t('listCard.view')" :description="t('listCard.columnsText')" :close-label="t('listCard.done')" @update:open="emit('update:open', $event)">
    <div class="grid gap-4 text-sm" data-testid="view-panel">
      <div class="grid grid-cols-3 gap-1 rounded-md bg-muted p-1" role="radiogroup" :aria-label="t('listCard.view')">
        <button v-for="v in LIST_VIEWS" :key="v.id" type="button" role="radio" :aria-checked="view === v.id" :title="t(`listCard.viewHints.${v.id}`)" :data-view="v.id" :class="['flex min-h-14 flex-col items-center justify-center gap-1 rounded px-1 text-center text-xs font-medium', view === v.id ? 'bg-background shadow' : 'text-muted-foreground']" @click="setView(v.id)"><Icon :name="v.icon" :size="16" />{{ t(`listCard.views.${v.id}`) }}</button>
      </div>
      <div>
        <div class="mb-1 flex items-center justify-between"><p class="text-xs font-medium text-muted-foreground">{{ t('listCard.columns') }}</p><Button variant="ghost" size="sm" class="h-7" :disabled="!choice.order && !off.length" @click="resetColumns">{{ t('listCard.reset') }}</Button></div>
        <ul ref="listEl" class="rounded-lg border">
          <li v-for="(c, i) in rows" :key="c.key" :data-col="c.identity ? undefined : c.key" :class="['flex min-h-11 items-center gap-2 border-b px-2 last:border-b-0', dragged === c.key && 'bg-accent']">
            <span v-if="c.identity" class="grid h-9 w-8 place-items-center text-muted-foreground/60"><Icon name="Lock" :size="13" /></span>
            <span v-else class="grid h-9 w-8 cursor-grab touch-none place-items-center rounded text-muted-foreground hover:bg-accent active:cursor-grabbing" data-grip aria-hidden="true" @pointerdown.prevent="dragStart($event, c)" @pointermove="dragOver" @pointerup="dragged = null" @pointercancel="dragged = null"><Icon name="GripVertical" :size="15" /></span>
            <div class="flex min-w-0 flex-1 items-center gap-2.5">
              <Checkbox :model-value="shown(c)" :disabled="c.identity" :aria-label="t('listCard.showColumn', { label: c.label })" @update:model-value="flip(c)" />
              <span :class="['min-w-0 flex-1 break-words py-2.5', !c.identity && 'cursor-pointer', !shown(c) && 'text-muted-foreground']" @click="flip(c)">{{ c.label }}</span>
            </div>
            <span v-if="c.identity" class="pr-2 text-xs text-muted-foreground">{{ t('listCard.alwaysFirst') }}</span>
            <template v-else>
              <Button variant="ghost" size="icon-sm" :disabled="i <= 1" :aria-label="t('listCard.moveUp', { label: c.label })" @click="move(c.key, i - 2)"><Icon name="ChevronUp" :size="15" /></Button>
              <Button variant="ghost" size="icon-sm" :disabled="i === rows.length - 1" :aria-label="t('listCard.moveDown', { label: c.label })" @click="move(c.key, i)"><Icon name="ChevronDown" :size="15" /></Button>
            </template>
          </li>
        </ul>
      </div>
      <div class="grid gap-1.5">
        <p class="text-xs font-medium text-muted-foreground">{{ t('listCard.tableRows') }}</p>
        <div class="grid grid-cols-2 gap-1 rounded-md bg-muted p-1" role="radiogroup" :aria-label="t('listCard.tableRows')">
          <button v-for="o in heights" :key="o.icon" type="button" role="radio" :aria-checked="compact === o.compact" :class="['flex h-8 items-center justify-center gap-1.5 rounded text-xs font-medium', compact === o.compact ? 'bg-background shadow' : 'text-muted-foreground']" @click="save({ compact: o.compact })"><Icon :name="o.icon" :size="14" />{{ o.label }}</button>
        </div>
      </div>
    </div>
  </AppDialog>
</template>
