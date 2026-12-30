<script setup lang="ts" generic="T">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useSlots, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import { useIsPhone } from '@/app/composables/useIsPhone'
import { ListCell } from '@/components/app/list-card/ListCell'
import ListTick from '@/components/app/list-card/ListTick.vue'
import type { ListCardList, ListRowsProps } from '@/components/app/list-card/types'
import { atRight, cellText, useListRows } from '@/components/app/list-card/useListRows'
import { useFillScreen } from '@/components/app/list-card/useFillScreen'
import { fitColumns, tableColumns, type FitResult } from '@/components/app/list-card/views'

/*
 * A list as a table. `fit`: the columns that fit whole, the others behind "+N more", which opens them under the row.
 * Without it (the full table): every column, scrolling inside the card with the header, the name and the row's buttons
 * in sight. Each column's own width is read from the page once per set of rows, with every column drawn, before
 * anything is painted; so a column goes behind "+N more" before its text would break, and only a very long text wraps.
 */
const props = defineProps<ListRowsProps<T> & { fit?: boolean; compact?: boolean }>()
const emit = defineEmits<{ open: [row: T] }>()
const slots = useSlots()
const { t } = useI18n()
/** A text wider than this wraps (px); in the full table, twice this. A name takes its whole column when the table has width to spare. */
const LONG = 420
/** The arrow column of compact rows (px). */
const ARROW = 32
/** An icon tile and the gap after it (px). */
const ICON = 52

const phone = useIsPhone()
/* compact rows and a phone have no line under the name: it is a column */
const asColumn = computed(() => !!props.compact || phone.value)

const { batchOn, ticked, keyOf, name, flags, press, onRow, sortBy, isOpen, toggle, toggleAll, motion } = useListRows(props, (r) => emit('open', r))
const cols = computed(() => tableColumns(props.columns, { asColumn: asColumn.value, text: props.baseMeta, label: props.metaLabel || t('listCard.details'), used: props.rows.some((r) => !!props.baseMeta?.(r)) }))

const root = ref<HTMLElement | null>(null)
const room = ref(0)
/** The room inside the name's cell, as the browser shared the width out. */
const nameRoom = ref(0)
const fill = useFillScreen(root, () => !props.fit && !phone.value)
/* another page of rows starts at its first */
watch(
  () => (props.list as ListCardList | undefined)?.page?.value,
  () => root.value?.scrollTo?.({ top: 0 }),
)
const widths = ref<Record<string, number> | null>(null)
function inName(): number {
  const id = root.value?.querySelector<HTMLElement>('thead th.lt-id')
  if (!id) return 0
  const pad = getComputedStyle(id)
  return Math.max(LONG, Math.floor(id.getBoundingClientRect().width - parseFloat(pad.paddingLeft) - parseFloat(pad.paddingRight)) - 1)
}
function measure() {
  const el = root.value
  if (!el?.clientWidth) return
  const w: Record<string, number> = {}
  el.querySelectorAll<HTMLElement>('thead th[data-k]').forEach((th) => (w[th.dataset.k!] = Math.ceil(th.getBoundingClientRect().width)))
  nameRoom.value = inName()
  room.value = el.clientWidth
  widths.value = w
  if (!props.fit) void nextTick(() => (nameRoom.value = Math.max(nameRoom.value, inName()))) // a name on one line makes its column wider once more
}
function again() {
  widths.value = null
  void nextTick(measure)
}
let ro: ResizeObserver | null = null
onMounted(() => {
  measure()
  void document.fonts?.ready.then(again)
  if (typeof ResizeObserver === 'undefined' || !root.value) return
  ro = new ResizeObserver(() => {
    const w = root.value?.clientWidth ?? 0
    if (!w) return
    if (!widths.value) measure()
    else if (props.fit) room.value = w
    else if (w !== room.value) again()
  })
  ro.observe(root.value)
})
onBeforeUnmount(() => ro?.disconnect())
/* measured again when what is drawn changes, not on every render */
watch(() => JSON.stringify([props.fit, props.compact, batchOn.value, cols.value.map((c) => [c.key, c.label]), props.rows.map((r) => [keyOf(r), ...props.columns.map((c) => c.text(r))])]), again)

const layout = computed<FitResult<T>>(() => {
  const w = widths.value
  if (!props.fit || !w) return { live: cols.value, folded: [], nameMax: w ? nameRoom.value : 0 }
  return fitColumns(cols.value, w, room.value, { fixed: (w.__act ?? 0) + (w.__tick ?? 0), whenFolded: props.compact ? ARROW : 0, nameFirst: phone.value ? (slots.icon ? ICON : 0) : undefined })
})
const shows = (r: T) => layout.value.folded.length > 0 && isOpen(r)
const allOpen = computed(() => props.rows.length > 0 && props.rows.every(isOpen))
const line = (r: T) => (!asColumn.value && props.baseMeta?.(r)) || ''
const span = computed(() => layout.value.live.length + 2 + (batchOn.value ? 1 : 0) + (slots.actions ? 1 : 0))
const sorted = (c: { sort?: string }) => !!props.list && !!c.sort && props.list.sort.value === c.sort
/** A table row cannot collapse its height: a removed one fades, then the rest move up. */
function leave(el: Element, done: () => void) {
  if (!motion.M.live || !el.animate) return done()
  el.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 180, easing: 'ease-in' }).onfinish = done
}
</script>

<template>
  <div ref="root" :class="['lt', fit ? 'lt-fit' : 'lt-full', fit && !widths && 'lt-read', compact ? 'lt-compact' : 'lt-roomy']" :style="fill === null ? undefined : { maxHeight: `${fill}px` }" data-list-rows :data-view-is="fit ? 'fit' : 'full'">
    <table>
      <thead>
        <tr data-list-head>
          <th v-if="batchOn" data-k="__tick" class="lt-tick"></th>
          <th v-if="compact && layout.folded.length" class="lt-more"><button type="button" class="lt-arrow" :aria-expanded="allOpen" :aria-label="allOpen ? t('listCard.hideRestAll') : t('listCard.showRestAll')" @click="toggleAll(!allOpen)"><Icon name="ChevronRight" :size="14" :class="['transition-transform', allOpen && 'rotate-90']" /></button></th>
          <th v-for="c in layout.live" :key="c.key" :data-k="c.key" scope="col" :class="[c.identity && 'lt-id', atRight(c) && 'text-right']" :aria-sort="sorted(c) ? (list!.order.value === 'asc' ? 'ascending' : 'descending') : undefined">
            <button v-if="c.sort && list" type="button" class="inline-flex items-center gap-1 hover:text-foreground" :aria-label="t('listCard.sortBy', { label: c.label })" @click="sortBy(c)">{{ c.label }}<Icon v-if="sorted(c)" :name="list.order.value === 'asc' ? 'ChevronUp' : 'ChevronDown'" :size="12" /></button>
            <template v-else>{{ c.label }}</template>
          </th>
          <th v-if="$slots.actions" data-k="__act" class="lt-act"><span class="sr-only">{{ t('listCard.actions') }}</span></th>
        </tr>
      </thead>
      <TransitionGroup :css="false" @leave="leave">
        <tbody v-for="(r, n) in rows" :key="keyOf(r)" :class="[rowClass?.(r), ...motion.rowClass(keyOf(r), n)]" :style="motion.rowStyle(n)" data-list-row>
          <tr :class="[(clickable || batchOn) && 'cursor-pointer', batchOn && 'select-none', shows(r) && 'lt-open', batchOn && ticked(r) && 'lt-ticked']" v-on="press(r)">
            <td v-if="batchOn" class="lt-tick"><ListTick :on="ticked(r)" :label="t('listCard.tick', { name: cellText(name, r) })" @tick="onRow($event, r)" /></td>
            <td v-if="compact && layout.folded.length" class="lt-more" data-stop><button type="button" class="lt-arrow" :aria-expanded="shows(r)" :aria-label="t(shows(r) ? 'listCard.hideRest' : 'listCard.showRest', { name: cellText(name, r) })" @click="toggle(r)"><Icon name="ChevronRight" :size="14" :class="['transition-transform', shows(r) && 'rotate-90']" /></button></td>
            <td v-for="c in layout.live" :key="c.key" :class="[c.identity && 'lt-id', atRight(c) && 'tnum text-right', c.hero && 'font-semibold', c.muted && 'text-muted-foreground']" :data-list-figure="c.hero ? '' : undefined">
              <div v-if="c.identity" class="flex items-center gap-2" :style="{ paddingLeft: c.indent ? `${c.indent(r) * (compact ? 0.7 : 1)}px` : undefined, maxWidth: `${layout.nameMax || LONG}px` }">
                <span v-if="$slots.icon" class="lt-icon shrink-0"><slot name="icon" :row="r" /></span>
                <div class="min-w-0">
                  <div class="lt-line">
                    <div :class="['lt-text lt-name font-medium', c.mono && 'font-mono']" :role="clickable && !batchOn ? 'link' : undefined" :tabindex="clickable && !batchOn ? 0 : undefined" @keydown.enter.self="emit('open', r)"><ListCell :c="c" :row="r" :slots="$slots" /></div>
                    <template v-for="f in flags" :key="f.key"><ListCell v-if="cellText(f, r)" :c="f" :row="r" :slots="$slots" folded /></template>
                  </div>
                  <p v-if="!compact && (line(r) || layout.folded.length)" class="lt-meta">{{ line(r) }}<button v-if="layout.folded.length" type="button" :class="['lt-pill', !line(r) && '!ml-0']" :aria-expanded="shows(r)" @click.stop="toggle(r)">{{ shows(r) ? t('listCard.showLess') : t('listCard.more', { n: layout.folded.length }) }}</button></p>
                </div>
              </div>
              <div v-else :class="['lt-text', atRight(c) && 'ml-auto', c.mono && 'font-mono text-xs']" :style="{ maxWidth: `${fit ? LONG : LONG * 2}px` }"><ListCell :c="c" :row="r" :slots="$slots" /></div>
            </td>
            <td v-if="$slots.actions" class="lt-act" data-stop><div v-if="!batchOn" class="flex items-center justify-end gap-0.5"><slot name="actions" :row="r" /></div></td>
          </tr>
          <tr v-if="shows(r)" class="lt-detail" data-list-more>
            <td :colspan="span" :class="$slots.icon && 'lt-under'">
              <dl>
                <div v-for="c in layout.folded" :key="c.key"><dt>{{ c.label }}</dt><dd :class="atRight(c) && 'tnum'"><ListCell v-if="cellText(c, r) || $slots[`cell-${c.key}`]" :c="c" :row="r" :slots="$slots" folded /><template v-else>–</template></dd></div>
              </dl>
            </td>
          </tr>
        </tbody>
      </TransitionGroup>
    </table>
    <p v-if="!rows.length" class="grid h-32 place-items-center px-4 text-center text-sm text-muted-foreground">{{ empty || t('listCard.empty') }}</p>
  </div>
</template>
