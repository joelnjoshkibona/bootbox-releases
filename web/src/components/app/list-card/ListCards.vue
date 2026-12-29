<script setup lang="ts" generic="T">
import { computed, useSlots } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import { ListCell } from '@/components/app/list-card/ListCell'
import ListTick from '@/components/app/list-card/ListTick.vue'
import type { ListRowsProps } from '@/components/app/list-card/types'
import { cellText, useListRows } from '@/components/app/list-card/useListRows'

/*
 * A list as cards, as many beside each other as fit: the name with its badges and the status at the right
 * of its line, the line under it, then labeled lines, the most important first, and "Show N more" for the rest. In a list
 * with a number, the status (left) and the number (right) have a line of their own. A module with its own card gives a
 * #card slot.
 */
const props = defineProps<ListRowsProps<T>>()
const emit = defineEmits<{ open: [row: T] }>()
const slots = useSlots()
const { t } = useI18n()
const LINES = 2

const { batchOn, ticked, keyOf, name, flags, press, onRow, isOpen, toggle, motion } = useListRows(props, (r) => emit('open', r))
const parts = computed(() => {
  const all = props.columns.filter((c) => !c.flag && !c.identity)
  return {
    status: all.find((c) => c.status),
    hero: all.find((c) => c.hero),
    badges: [...all.filter((c) => c.fold === 'badge' && !c.status), ...flags.value],
    rest: all.filter((c) => !c.hero && !c.status && c.fold !== 'badge').sort((a, b) => a.priority - b.priority),
  }
})
/** One line more is shorter than a button that hides it. */
function lines(r: T) {
  const has = parts.value.rest.filter((c) => cellText(c, r))
  const few = has.length <= LINES + 1
  return { shown: few || isOpen(r) ? has : has.slice(0, LINES), more: few ? 0 : has.length - LINES }
}
</script>

<template>
  <div data-list-rows data-view-is="cards">
    <p v-if="!rows.length" class="grid h-32 place-items-center px-4 text-center text-sm text-muted-foreground">{{ empty || t('listCard.empty') }}</p>
    <div v-else-if="slots.card" class="lc-grid"><slot v-for="r in rows" :key="keyOf(r)" name="card" :row="r" /></div>
    <TransitionGroup v-else tag="div" class="lc-grid" :css="false" @leave="motion.leave">
      <article v-for="(r, n) in rows" :key="keyOf(r)" :class="['lc-card', ...motion.rowClass(keyOf(r), n), (clickable || batchOn) && 'cursor-pointer hover:bg-accent/50', batchOn && 'select-none', batchOn && ticked(r) && 'lc-ticked', rowClass?.(r)]" :style="motion.rowStyle(n)" data-list-row v-on="press(r)">
        <div class="flex items-start gap-3">
          <ListTick v-if="batchOn" class="mt-0.5" :on="ticked(r)" :label="t('listCard.tick', { name: cellText(name, r) })" @tick="onRow($event, r)" />
          <div v-if="$slots.icon" class="shrink-0"><slot name="icon" :row="r" /></div>
          <div class="min-w-0 flex-1">
            <div class="lc-top">
              <span :class="['lt-name min-w-0 break-words font-medium', name.mono && 'font-mono text-[13px]']" :role="clickable && !batchOn ? 'link' : undefined" :tabindex="clickable && !batchOn ? 0 : undefined" @keydown.enter.self="emit('open', r)"><ListCell :c="name" :row="r" :slots="$slots" /></span>
              <template v-for="c in parts.badges" :key="c.key"><ListCell v-if="cellText(c, r)" :c="c" :row="r" :slots="$slots" folded /></template>
              <div v-if="parts.status && !parts.hero && cellText(parts.status, r)" class="lc-status"><ListCell :c="parts.status" :row="r" :slots="$slots" folded /></div>
            </div>
            <p v-if="baseMeta?.(r)" class="mt-0.5 text-xs text-muted-foreground [overflow-wrap:anywhere]">{{ baseMeta(r) }}</p>
          </div>
          <div v-if="$slots.actions && !batchOn" class="-mr-2 -mt-1 flex shrink-0 items-center justify-end gap-1" data-stop><slot name="actions" :row="r" /></div>
        </div>
        <div v-if="parts.hero" class="mt-2 flex items-center justify-between gap-3">
          <span v-if="parts.status" class="min-w-0"><ListCell v-if="cellText(parts.status, r)" :c="parts.status" :row="r" :slots="$slots" folded /></span>
          <span class="tnum ml-auto text-right font-semibold" data-list-figure><ListCell :c="parts.hero" :row="r" :slots="$slots" /></span>
        </div>
        <template v-for="l in [lines(r)]" :key="l.more">
          <dl v-if="l.shown.length" class="lc-lines"><div v-for="c in l.shown" :key="c.key"><dt>{{ c.label }}</dt><dd :class="c.right && 'tnum'"><ListCell :c="c" :row="r" :slots="$slots" folded /></dd></div></dl>
          <button v-if="l.more" type="button" class="lc-more" :aria-expanded="isOpen(r)" @click.stop="toggle(r)">{{ isOpen(r) ? t('listCard.showLess') : t('listCard.showMore', { n: l.more }) }}<Icon :name="isOpen(r) ? 'ChevronUp' : 'ChevronDown'" :size="13" /></button>
        </template>
      </article>
    </TransitionGroup>
  </div>
</template>
