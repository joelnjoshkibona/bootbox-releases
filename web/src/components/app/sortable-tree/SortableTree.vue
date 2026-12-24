<script setup lang="ts" generic="T extends SortableItem">
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'
import { nextTick, reactive, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { childrenOf, moveItem, normalize, orderOf, sameOrder, stepItem, topLevel, type SortKey, type SortOrderEntry, type SortableItem } from '@/components/app/sortable-tree/sortable'

/**
 * Two-level drag-to-reorder tree (Menu Management; prototype MenusPage). Parents reorder among the top level;
 * children reorder inside their parent and move across parents and groups (dropping a child on another parent puts it
 * last in that parent). Only the grip handle starts a drag. Keyboard: focus the grip, Enter/Space picks the row up,
 * Up/Down move it (a child crosses into the neighboring parent at either end), Enter/Space drops, Escape cancels.
 * Pointer drag uses native HTML5 drag and drop (no touch drag on phones; use the keyboard model or the row's own
 * editor there). `reorder` fires once per finished move with the whole new order.
 *
 * Items are a flat list: `{ id, parent_id, group_label?, …your fields }`. The row content is the #row slot.
 */
const props = withDefaults(
  defineProps<{
    items: T[]
    disabled?: boolean
    /** Accessible name of an item (grip label, announcements); defaults to title / label / name. */
    label?: (item: T) => string
    /** Whether a top-level row accepts children (default: it has some, or `is_parent` is set). */
    canHaveChildren?: (item: T) => boolean
    class?: string
  }>(),
  { disabled: false },
)
const emit = defineEmits<{ reorder: [order: SortOrderEntry[]] }>()
defineSlots<{
  row(p: { item: T; depth: 0 | 1; children: number; collapsed: boolean; toggle: () => void; dragging: boolean; grabbed: boolean }): unknown
}>()

const { t } = useI18n()
const root = ref<HTMLElement | null>(null)
const local = shallowRef<T[]>(normalize(props.items))
const collapsed = reactive<Record<string, boolean>>({})
const armed = ref<SortKey | null>(null)
const drag = ref<SortKey | null>(null)
const grabbed = ref<SortKey | null>(null)
const live = ref('')
let snapshot: T[] = []
let dropped = false
let refocusing = false

watch(
  () => props.items,
  (items) => {
    if (drag.value == null && grabbed.value == null) local.value = normalize(items)
  },
  { deep: true },
)

const nameOf = (i: T) => (props.label ? props.label(i) : String(i.title ?? i.label ?? i.name ?? i.id))
const find = (id: SortKey) => local.value.find((i) => i.id === id)
const kids = (id: SortKey) => childrenOf(local.value, id)
const tops = () => topLevel(local.value)
const accepts = (i: T) => (props.canHaveChildren ? props.canHaveChildren(i) : (i.is_parent ?? kids(i.id).length > 0))
const isCollapsed = (id: SortKey) => !!collapsed[String(id)]
const heading = (list: T[], ci: number) => (list[ci].group_label && (ci === 0 || list[ci - 1].group_label !== list[ci].group_label) ? list[ci].group_label : '')

function commit() {
  if (!sameOrder(snapshot, local.value)) emit('reorder', orderOf(local.value))
}

/* ---- pointer: native drag and drop, started from the grip only ---- */
function startDrag(e: DragEvent, id: SortKey) {
  if (props.disabled) return e.preventDefault()
  drag.value = id
  dropped = false
  snapshot = local.value
  if (e.dataTransfer) {
    e.dataTransfer.effectAllowed = 'move'
    try {
      e.dataTransfer.setData('text/plain', String(id))
    } catch {
      /* some browsers refuse custom data */
    }
  }
}
const after = (e: DragEvent) => {
  const r = (e.currentTarget as HTMLElement).getBoundingClientRect()
  return e.clientY > r.top + r.height / 2
}
function overTop(e: DragEvent, target: T) {
  const src = drag.value == null ? undefined : find(drag.value)
  if (!src) return
  e.preventDefault()
  if (src.parent_id == null) {
    if (src.id === target.id) return
    const order = tops()
    const from = order.findIndex((i) => i.id === src.id)
    let to = order.findIndex((i) => i.id === target.id) + (after(e) ? 1 : 0)
    if (from < to) to--
    if (to !== from) local.value = moveItem(local.value, src.id, { parent_id: null, index: to })
  } else if (src.parent_id !== target.id && accepts(target)) {
    local.value = moveItem(local.value, src.id, { parent_id: target.id, index: kids(target.id).length })
    collapsed[String(target.id)] = false
  }
}
function overChild(e: DragEvent, target: T) {
  const src = drag.value == null ? undefined : find(drag.value)
  if (!src || src.parent_id == null || src.id === target.id || target.parent_id == null) return
  e.preventDefault()
  e.stopPropagation()
  const sibs = kids(target.parent_id)
  const si = src.parent_id === target.parent_id ? sibs.findIndex((i) => i.id === src.id) : -1
  let idx = sibs.findIndex((i) => i.id === target.id) + (after(e) ? 1 : 0)
  if (si > -1 && si < idx) idx--
  if (si === idx && (src.group_label ?? null) === (target.group_label ?? null)) return
  local.value = moveItem(local.value, src.id, { parent_id: target.parent_id, index: idx, group: target.group_label })
}
function endDrag() {
  if (drag.value != null) {
    if (!dropped) local.value = snapshot
    else commit()
  }
  drag.value = null
  armed.value = null
}
const overRoot = (e: DragEvent) => {
  if (drag.value != null) e.preventDefault()
}

/* ---- keyboard: grip → pick up, arrows move, Enter drops, Escape cancels ---- */
function where(id: SortKey): string {
  const i = find(id)
  if (!i) return ''
  const sibs = i.parent_id == null ? tops() : kids(i.parent_id)
  const p = i.parent_id == null ? '' : nameOf(find(i.parent_id) as T)
  return t(i.parent_id == null ? 'sortableTree.position' : 'sortableTree.positionIn', { n: sibs.findIndex((s) => s.id === id) + 1, total: sibs.length, parent: p })
}
function grab(item: T) {
  grabbed.value = item.id
  snapshot = local.value
  live.value = t('sortableTree.grabbed', { name: nameOf(item), where: where(item.id) })
}
async function keyMove(id: SortKey, dir: -1 | 1) {
  const next = stepItem(local.value, id, dir, accepts)
  if (sameOrder(next, local.value)) return
  refocusing = true
  local.value = next
  const p = find(id)
  if (p?.parent_id != null) collapsed[String(p.parent_id)] = false
  live.value = t('sortableTree.moved', { name: nameOf(find(id) as T), where: where(id) })
  await nextTick()
  root.value?.querySelector<HTMLElement>(`[data-grip="${String(id)}"]`)?.focus()
  refocusing = false
}
function release(save: boolean) {
  const id = grabbed.value
  if (id == null) return
  const item = find(id)
  if (save) {
    commit()
    live.value = t('sortableTree.dropped', { name: item ? nameOf(item) : '', where: where(id) })
  } else {
    local.value = snapshot
    live.value = t('sortableTree.canceled', { name: item ? nameOf(item) : '' })
  }
  grabbed.value = null
}
function onGripKey(e: KeyboardEvent, item: T) {
  if (props.disabled) return
  const k = e.key
  if (grabbed.value == null) {
    if (k === 'Enter' || k === ' ') {
      e.preventDefault()
      grab(item)
    }
    return
  }
  if (grabbed.value !== item.id) return
  if (k === 'ArrowUp' || k === 'ArrowDown') {
    e.preventDefault()
    void keyMove(item.id, k === 'ArrowUp' ? -1 : 1)
  } else if (k === 'Enter' || k === ' ') {
    e.preventDefault()
    release(true)
  } else if (k === 'Escape') {
    e.preventDefault()
    e.stopPropagation()
    release(false)
  }
}
const onGripBlur = () => {
  if (grabbed.value != null && !refocusing) release(false)
}
</script>

<template>
  <div ref="root">
    <ul :class="cn('divide-y', $props.class)" @dragover="overRoot" @drop="dropped = true">
      <li v-for="p in tops()" :key="p.id" :class="drag === p.id && 'opacity-40'">
        <div :draggable="armed === p.id" :class="['relative flex items-center gap-3 px-3 py-2.5', grabbed === p.id && 'bg-accent/60']" @dragstart="startDrag($event, p.id)" @dragover="overTop($event, p)" @dragend="endDrag">
          <button type="button" :data-grip="p.id" :disabled="disabled" class="grid h-7 w-6 shrink-0 cursor-grab place-items-center rounded text-muted-foreground/70 hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring active:cursor-grabbing disabled:cursor-default disabled:opacity-40" :aria-label="t('sortableTree.reorder', { name: nameOf(p) })" :aria-pressed="grabbed === p.id" :title="t('sortableTree.drag')" @pointerdown="armed = p.id" @pointerup="armed = null" @pointercancel="armed = null" @keydown="onGripKey($event, p)" @blur="onGripBlur"><Icon name="GripVertical" :size="15" /></button>
          <div class="min-w-0 flex-1"><slot name="row" :item="p" :depth="0" :children="kids(p.id).length" :collapsed="isCollapsed(p.id)" :toggle="() => (collapsed[String(p.id)] = !collapsed[String(p.id)])" :dragging="drag === p.id" :grabbed="grabbed === p.id" /></div>
        </div>
        <ul v-if="kids(p.id).length && !isCollapsed(p.id)" class="pb-1.5">
          <template v-for="(c, ci) in kids(p.id)" :key="c.id">
            <li v-if="heading(kids(p.id), ci)" class="pl-[4.6rem] pt-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ heading(kids(p.id), ci) }}</li>
            <li :draggable="armed === c.id" :class="['relative flex items-center gap-3 py-1.5 pl-9 pr-3', drag === c.id && 'opacity-40', grabbed === c.id && 'bg-accent/60']" @dragstart.stop="startDrag($event, c.id)" @dragover="overChild($event, c)" @dragend="endDrag">
              <span :class="['absolute left-[1.55rem] top-0 h-full w-px bg-border', ci === kids(p.id).length - 1 && '!h-1/2']"></span><span class="absolute left-[1.55rem] top-1/2 h-px w-3 bg-border"></span>
              <button type="button" :data-grip="c.id" :disabled="disabled" class="grid h-7 w-6 shrink-0 cursor-grab place-items-center rounded text-muted-foreground/70 hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring active:cursor-grabbing disabled:cursor-default disabled:opacity-40" :aria-label="t('sortableTree.reorder', { name: nameOf(c) })" :aria-pressed="grabbed === c.id" @pointerdown="armed = c.id" @pointerup="armed = null" @pointercancel="armed = null" @keydown="onGripKey($event, c)" @blur="onGripBlur"><Icon name="GripVertical" :size="14" /></button>
              <div class="min-w-0 flex-1"><slot name="row" :item="c" :depth="1" :children="0" :collapsed="false" :toggle="() => undefined" :dragging="drag === c.id" :grabbed="grabbed === c.id" /></div>
            </li>
          </template>
        </ul>
      </li>
    </ul>
    <p class="sr-only" role="status" aria-live="polite">{{ live }}</p>
  </div>
</template>
