<script setup lang="ts" generic="T">
import type { ListController } from '@/components/app/list-toolbar/types'
import { Badge } from '@/components/ui/badge'
import { Icon } from '@/components/ui/icon'
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import { computed, onBeforeUnmount, onMounted, reactive, ref, useSlots } from 'vue'
import { useI18n } from 'vue-i18n'
import { foldColumns, foldedText, measureMeta, metaLine } from '@/components/app/list-card/fold'
import type { ListColumn } from '@/components/app/list-card/types'
import type { BatchController } from '@/components/app/list-card/useBatch'
import { Collapse, useListMotion } from '@/components/app/motion'

/*
 * ListRows (prototype parts_listcard.js ListRows): the rows of a ListCard, one CSS grid per row driven by the
 * module's columns. The card measures its own width (ResizeObserver, never the viewport) and folds columns instead of
 * switching layouts: the highest priority number folds first; identity and hero never fold; a status column folds
 * right (above the hero); badge columns fold to the title line; meta columns to a meta line of at most two measured
 * lines, then a "+N more" chip opens a label/value strip. The whole row opens the record; no arrow says so. On a phone
 * (a card under 480px), and on any tight card, the title has the full width and the hero sits under it at the card's right
 * edge, so the numbers line up: beside the status, or beside the meta line when the list has none. A status with no hero
 * stays beside the title while the widest title fits next to the widest pill, else it goes under it too. A tight row's
 * actions sit level with the title while the name keeps 140px, else behind a "⋮" there. Nothing is cut: every text wraps (a long word breaks where it must), and the width the identity can
 * spare goes to the columns whose words need it (fold.ts), so a column is as wide as its longest text where the card
 * has the room. Nothing ever scrolls sideways.
 * while the list's batch mode is on (useBatch), every row has a tick box and is announced as a checkbox; a tap or
 * Space ticks it instead of opening the record, and the row actions are hidden. On a touch screen a long press on a row
 * starts batch mode with that row ticked.
 * The first folded meta value joins an empty meta line whole and the "+N more" strip wraps; per column, `wrap`
 * joins the meta line whole wherever it falls, `foldText` is its text where it folds, `foldSlot` draws its cell slot
 * there (a related link).
 */
const props = withDefaults(
  defineProps<{
    columns: ListColumn<T>[]
    rows: T[]
    /** Header sort; folded columns stay sortable through the card's Sort control. */
    list?: ListController & { batch?: BatchController }
    rowKey?: (row: T) => string | number
    /** The module's always-on meta text; folded meta columns follow it. */
    baseMeta?: (row: T) => string
    /** Width the #actions slot needs in the grid. */
    actionsWidth?: number
    /** Empty-state line when the default empty text does not fit. */
    empty?: string
    /** false for lists with no record page: no link role. */
    clickable?: boolean
    rowClass?: (row: T) => string | string[] | Record<string, boolean> | undefined
  }>(),
  {
    list: undefined,
    rowKey: (r: T) => (r as { id?: string | number }).id ?? '',
    baseMeta: () => '',
    actionsWidth: 40,
    empty: '',
    clickable: true,
    rowClass: () => '',
  },
)
const emit = defineEmits<{ open: [row: T] }>()
defineSlots<{
  icon?: (p: { row: T }) => unknown
  actions?: (p: { row: T }) => unknown
  /** `folded`: the cell drawn where its column folds (a status under the name; with `foldSlot`, the title line, the meta line, the strip). */
  [cell: `cell-${string}`]: ((p: { row: T; folded?: boolean }) => unknown) | undefined
}>()
const slots = useSlots()
const { t } = useI18n()

const root = ref<HTMLElement | null>(null)
const width = ref(1024)
let ro: ResizeObserver | null = null
onMounted(() => {
  const w0 = root.value?.clientWidth
  if (w0) width.value = w0
  if (typeof ResizeObserver === 'undefined' || !root.value) return
  ro = new ResizeObserver((es) => {
    const w = Math.round(es[0].contentRect.width)
    if (w > 0) width.value = w
  })
  ro.observe(root.value)
})
onBeforeUnmount(() => ro?.disconnect())
/* The meta line is measured on a canvas in 12px Geist: measure again once the web fonts are in, or a row measured with
   the fallback face keeps a shorter meta line than it should. */
const fontsIn = ref(0)
onMounted(() => void document.fonts?.ready.then(() => fontsIn.value++))

const L = computed(() => {
  void fontsIn.value
  return foldColumns(width.value, props.columns, { actions: !!slots.actions, actionsWidth: props.actionsWidth, rows: props.rows, icon: !!slots.icon, measure: measureMeta })
})
const idCol = computed(() => props.columns.find((c) => c.identity) ?? props.columns[0])

/** The chip rides on the last meta part. */
const chipIn = (v: { r: T; parts: string[]; rest: unknown[] }, i: number) => !!v.rest.length && i === v.parts.length - 1
const chip = "relative z-10 ml-1.5 inline-flex min-h-6 items-center whitespace-nowrap rounded-full border bg-card px-2.5 align-middle text-[11px] font-medium text-foreground before:absolute before:-inset-x-1 before:-inset-y-2 before:content-[''] hover:bg-accent"
/** Which rows have their "+N more" strip open: page state, never in the URL. */
const open = reactive<Record<string, boolean>>({})
const view = computed(() =>
  props.rows.map((r) => {
    void fontsIn.value
    const k = String(props.rowKey(r))
    const m = metaLine(r, L.value, props.baseMeta(r) || '', measureMeta)
    const isOpen = m.rest.length > 0 && !!open[k]
    const n = isOpen ? (props.baseMeta(r) ? 1 : 0) : m.parts.length
    return { r, k, parts: m.parts.slice(0, n), cols: m.cols.slice(0, n), rest: m.rest, isOpen }
  }),
)
const txt = (c: ListColumn<T>, r: T) => {
  const v = c.text(r)
  return v === null || v === undefined ? '' : String(v)
}

/* Batch mode */
const batch = computed(() => props.list?.batch ?? null)
const bOn = computed(() => !!batch.value?.on)
let pressT: ReturnType<typeof setTimeout> | undefined
let pressed = false
let touch = false
function pressStart(e: PointerEvent, r: T) {
  touch = e.pointerType !== 'mouse'
  const b = batch.value
  if (!b || bOn.value || !b.usable() || !touch) return
  pressed = false
  clearTimeout(pressT)
  pressT = setTimeout(() => {
    pressed = true
    b.start(r)
    navigator.vibrate?.(15)
  }, 500)
}
const pressEnd = () => clearTimeout(pressT)
/** The long press is the list's, not the browser's menu. */
function onCtx(e: Event) {
  if (touch && batch.value?.usable()) e.preventDefault()
}
onBeforeUnmount(() => clearTimeout(pressT))

function onRow(e: Event, r: T) {
  if (pressed) {
    pressed = false
    return
  }
  if (bOn.value) {
    if ((e.target as HTMLElement | null)?.closest('a,[data-stop]')) return
    batch.value!.tick(r)
    return
  }
  if (!props.clickable) return
  if ((e.target as HTMLElement | null)?.closest('button,a,input,select,textarea,label,[role=combobox],[data-stop]')) return
  emit('open', r)
}
function sortBy(c: ListColumn<T>) {
  const l = props.list
  if (!l || !c.sort) return
  if (l.sort.value === c.sort) l.setSort(c.sort, l.order.value === 'asc' ? 'desc' : 'asc')
  else l.setSort(c.sort, 'asc')
}
/** The lines under a tight row's title go on under its actions, to the card's edge. */
const reach = computed(() => (L.value.under.reach ? { marginRight: `${-L.value.under.reach}px` } : undefined))
const head = (c: ListColumn<T>) => (L.value.tight && c.short ? c.short : c.label)

/* the first load rises in; on the same query a new row highlights, a changed row flashes, a removed row collapses */
const sig = () => {
  const l = props.list
  return l ? JSON.stringify([l.filters.value, l.sort.value, l.order.value, l.search.value]) : ''
}
const motion = useListMotion(() => props.rows, (r) => String(props.rowKey(r)), sig)

defineExpose({ layout: L, width })
</script>

<template>
  <div ref="root" class="min-w-0" :class="L.tight && 'lr-tight'" data-list-rows>
    <div class="grid min-h-9 items-center gap-x-4 border-b px-4 py-1.5 text-xs font-medium text-muted-foreground" :style="{ gridTemplateColumns: L.tpl }" data-list-head>
      <template v-for="c in L.gridCols" :key="c.key">
        <button v-if="c.sort && list" type="button" :class="['flex min-w-0 items-center gap-1 text-left hover:text-foreground', (c.hero || c.right) && 'justify-end text-right']" :aria-label="t('listCard.sortBy', { label: c.label })" @click="sortBy(c)">
          <span class="min-w-0 break-words">{{ head(c) }}</span><Icon v-if="list.sort.value === c.sort" :name="list.order.value === 'asc' ? 'ChevronUp' : 'ChevronDown'" :size="12" />
        </button>
        <span v-else :class="['min-w-0 break-words', (c.hero || c.right) && 'text-right']">{{ head(c) }}</span>
      </template>
      <span v-if="L.statusF && !L.hero && !L.stack" class="min-w-0 break-words text-right">{{ head(L.statusF) }}</span><span v-if="L.actCol || L.actTop || L.actBelow"></span>
    </div>
    <p v-if="!rows.length" class="grid h-32 place-items-center px-4 text-center text-sm text-muted-foreground">{{ empty || t('listCard.empty') }}</p>
    <TransitionGroup :css="false" @leave="motion.leave">
      <div v-for="(v, n) in view" :key="v.k" class="lr-item">
        <div
          :role="bOn ? 'checkbox' : clickable ? 'link' : undefined"
          :aria-checked="bOn ? batch!.isTicked(v.r) : undefined"
          :tabindex="bOn || clickable ? 0 : undefined"
          :aria-label="bOn || clickable ? txt(idCol, v.r) : undefined"
          :class="['grid min-h-14 gap-x-4 border-b px-4 py-2 outline-none hover:bg-accent/60 focus-visible:bg-accent/60', bOn ? 'cursor-pointer select-none transition-colors' : clickable ? 'press-row cursor-pointer' : 'transition-colors', bOn && batch!.isTicked(v.r) && 'bg-primary/5', ...motion.rowClass(v.k, n), L.tight ? 'items-start' : 'items-center', v.isOpen && 'border-b-0 bg-accent/60', rowClass(v.r)]"
          :style="{ gridTemplateColumns: L.tpl, ...motion.rowStyle(n) }"
          data-list-row
          @click="onRow($event, v.r)"
          @keydown.enter="onRow($event, v.r)"
          @keydown.space="bOn && ($event.preventDefault(), onRow($event, v.r))"
          @pointerdown="pressStart($event, v.r)"
          @pointerup="pressEnd"
          @pointerleave="pressEnd"
          @pointercancel="pressEnd"
          @contextmenu="onCtx"
        >
          <template v-for="c in L.gridCols" :key="c.key">
            <div v-if="c === idCol" :class="['flex min-w-0 gap-3', L.tight ? 'items-start' : 'items-center']" :style="c.indent ? { paddingLeft: `${c.indent(v.r)}px` } : undefined">
              <span v-if="bOn" :class="['grid h-5 w-5 shrink-0 place-items-center self-center rounded border', batch!.isTicked(v.r) ? 'border-primary bg-primary text-primary-foreground' : 'border-input bg-background']" aria-hidden="true" data-tick><Icon v-if="batch!.isTicked(v.r)" name="Check" :size="13" /></span>
              <div v-if="$slots.icon" class="mt-px shrink-0"><slot name="icon" :row="v.r" /></div>
              <div class="min-w-0 flex-1">
                <div class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1">
                  <span :class="['min-w-0 break-words font-medium', c.mono && 'font-mono text-[13px]']"><slot :name="`cell-${c.key}`" :row="v.r">{{ txt(c, v.r) }}</slot></span>
                  <template v-for="b in L.badgeF" :key="b.key"><template v-if="foldedText(b, v.r)"><slot v-if="b.foldSlot" :name="`cell-${b.key}`" :row="v.r" :folded="true" /><Badge v-else :variant="b.variant ? b.variant(v.r) : 'outline'" :class="['max-w-full !whitespace-normal break-words', b.mono && 'font-mono font-medium']">{{ foldedText(b, v.r) }}</Badge></template></template>
                </div>
                <div v-if="L.stack && ((L.statusF && txt(L.statusF, v.r)) || (L.hero && !L.under.share))" class="mt-1 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1" :style="reach" data-list-stack>
                  <slot v-if="L.statusF && txt(L.statusF, v.r)" :name="`cell-${L.statusF.key}`" :row="v.r" :folded="true"><Badge :variant="L.statusF.variant ? L.statusF.variant(v.r) : 'secondary'" class="max-w-full !whitespace-normal break-words">{{ txt(L.statusF, v.r) }}</Badge></slot>
                  <span v-if="L.hero" class="tnum ml-auto min-w-0 break-words text-right text-sm font-semibold" data-list-figure><slot :name="`cell-${L.hero.key}`" :row="v.r">{{ txt(L.hero, v.r) }}</slot></span>
                </div>
                <div v-if="v.parts.length || v.rest.length || L.under.share" :class="L.under.share && ['flex items-end justify-between gap-4', reach && 'mt-1']" :style="reach">
                  <p v-if="v.parts.length || v.rest.length" class="lr-meta min-w-0 mt-0.5 text-xs leading-[1.5] text-muted-foreground [overflow-wrap:anywhere]">
                    <!-- the last part and the "+N more" chip wrap together: the chip never drops onto a line of its own (2026-11-25 review), unless the part is longer than a line and wraps itself -->
                    <span v-for="(p, i) in v.parts" :key="i" :class="chipIn(v, i) && measureMeta(p) <= L.cap / 2 && 'whitespace-nowrap'"><span v-if="i" class="text-muted-foreground/60"> · </span><slot v-if="v.cols[i]?.foldSlot" :name="`cell-${v.cols[i]!.key}`" :row="v.r" :folded="true" /><template v-else>{{ p }}</template><button v-if="chipIn(v, i)" type="button" :class="chip" :aria-expanded="v.isOpen" @click.stop="open[v.k] = !open[v.k]">{{ v.isOpen ? t('listCard.showLess') : t('listCard.more', { n: v.rest.length }) }}</button></span>
                    <button v-if="v.rest.length && !v.parts.some((_, i) => chipIn(v, i))" type="button" :class="chip" :aria-expanded="v.isOpen" @click.stop="open[v.k] = !open[v.k]">{{ v.isOpen ? t('listCard.showLess') : t('listCard.more', { n: v.rest.length }) }}</button>
                  </p>
                  <span v-if="L.under.share && L.hero" class="tnum ml-auto max-w-[60%] shrink-0 break-words text-right text-sm font-semibold" data-list-figure><slot :name="`cell-${L.hero.key}`" :row="v.r">{{ txt(L.hero, v.r) }}</slot></span>
                </div>
              </div>
            </div>
            <div v-else-if="c.hero" class="min-w-0 text-right">
              <div v-if="L.statusF && txt(L.statusF, v.r)" class="mb-1"><slot :name="`cell-${L.statusF.key}`" :row="v.r" :folded="true"><Badge :variant="L.statusF.variant ? L.statusF.variant(v.r) : 'secondary'" class="max-w-full !whitespace-normal break-words">{{ txt(L.statusF, v.r) }}</Badge></slot></div>
              <p class="tnum break-words text-sm font-semibold"><slot :name="`cell-${c.key}`" :row="v.r">{{ txt(c, v.r) }}</slot></p>
              <p v-if="c.sub && !L.statusF" class="break-words text-[11px] text-muted-foreground">{{ c.sub }}</p>
            </div>
            <div v-else-if="c.status || c.fold === 'badge'" class="min-w-0"><slot :name="`cell-${c.key}`" :row="v.r"><Badge v-if="txt(c, v.r)" :variant="c.variant ? c.variant(v.r) : c.status ? 'secondary' : 'outline'" :class="['max-w-full !whitespace-normal break-words', c.mono && 'font-mono font-medium']">{{ txt(c, v.r) }}</Badge></slot></div>
            <div v-else :class="['min-w-0 break-words text-sm', c.right && 'tnum text-right', c.mono && 'font-mono text-xs', c.muted && 'text-muted-foreground']"><slot :name="`cell-${c.key}`" :row="v.r">{{ txt(c, v.r) }}</slot></div>
          </template>
          <div v-if="L.statusF && !L.hero && !L.stack" class="min-w-0 text-right"><slot :name="`cell-${L.statusF.key}`" :row="v.r"><Badge v-if="txt(L.statusF, v.r)" :variant="L.statusF.variant ? L.statusF.variant(v.r) : 'secondary'" class="max-w-full !whitespace-normal break-words">{{ txt(L.statusF, v.r) }}</Badge></slot></div>
          <div v-if="L.actCol" class="relative z-10 flex items-center justify-end gap-1" data-stop><slot v-if="!bOn" name="actions" :row="v.r" /></div>
          <div v-if="L.actTop" class="relative z-10 -mr-2 -mt-1 flex items-center justify-end gap-1" data-stop><slot v-if="!bOn" name="actions" :row="v.r" /></div>
          <PopoverRoot v-else-if="L.actBelow && !bOn">
            <PopoverTrigger as-child>
              <button type="button" class="relative z-10 -mr-2 -mt-1 grid h-8 w-8 place-items-center justify-self-end rounded-md text-muted-foreground hover:bg-accent hover:text-foreground" :aria-label="t('listCard.rowActions', { name: txt(idCol, v.r) })" data-stop @click.stop>
                <Icon name="EllipsisVertical" :size="18" />
              </button>
            </PopoverTrigger>
            <PopoverPortal>
              <PopoverContent align="end" :side-offset="4" :collision-padding="8" class="pop z-[95] flex items-center gap-1 rounded-md border bg-popover p-1 text-popover-foreground shadow-md" data-stop @click.stop>
                <slot name="actions" :row="v.r" />
              </PopoverContent>
            </PopoverPortal>
          </PopoverRoot>
        </div>
        <Collapse>
          <div v-if="v.isOpen" :class="['grid grid-cols-[repeat(auto-fill,minmax(200px,1fr))] gap-x-6 border-b bg-accent/60 px-4 pb-3 pt-1 text-xs', !L.tight && $slots.icon && 'pl-[68px]']" data-list-more>
            <div v-for="c in v.rest" :key="c.key" class="flex min-w-0 justify-between gap-3 border-b border-dashed py-1"><span class="text-muted-foreground">{{ c.label }}</span><span class="tnum min-w-0 break-words text-right"><slot v-if="c.foldSlot" :name="`cell-${c.key}`" :row="v.r" :folded="true" /><template v-else>{{ txt(c, v.r) }}</template></span></div>
          </div>
        </Collapse>
      </div>
    </TransitionGroup>
  </div>
</template>
