<script setup lang="ts">
import { intl } from '@/app/i18n'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { agenda, itemsOn, monthGrid, rangeOf, segment, weekDays, type CalendarItem, type CalendarSource, type CalendarMode } from '@/components/app/calendar/calendar'

/*
 * CalendarView: a month grid (Monday first; a day shows three records and "+n more"), a week (bars across
 * the days a record spans) or an agenda (the coming days as a list). It draws what it is given and says which record was
 * chosen (`open`); the page fetches, moves and filters.
 */
const props = defineProps<{ view: CalendarMode; anchor: string; items: CalendarItem[]; sources: CalendarSource[]; today: string }>()
const emit = defineEmits<{ open: [item: CalendarItem]; day: [day: string] }>()
const { t, locale } = useI18n()

/** A source's color as classes: written out whole so the stylesheet keeps them. */
const TONES: Record<string, string> = {
  blue: 'bg-blue-500/15 text-blue-800 border-blue-500/40 dark:text-blue-200',
  emerald: 'bg-emerald-500/15 text-emerald-800 border-emerald-500/40 dark:text-emerald-200',
  amber: 'bg-amber-500/15 text-amber-900 border-amber-500/40 dark:text-amber-200',
  violet: 'bg-violet-500/15 text-violet-800 border-violet-500/40 dark:text-violet-200',
  rose: 'bg-rose-500/15 text-rose-800 border-rose-500/40 dark:text-rose-200',
  cyan: 'bg-cyan-500/15 text-cyan-800 border-cyan-500/40 dark:text-cyan-200',
  lime: 'bg-lime-500/15 text-lime-900 border-lime-500/40 dark:text-lime-200',
  orange: 'bg-orange-500/15 text-orange-900 border-orange-500/40 dark:text-orange-200',
}
const colorOf = computed(() => Object.fromEntries(props.sources.map((s) => [s.module, TONES[s.color] ?? TONES.blue])))
const tone = (i: CalendarItem) => colorOf.value[i.module] ?? TONES.blue

const loc = computed(() => (intl(locale.value)))
const fmt = (d: string, o: Intl.DateTimeFormatOptions) => new Date(`${d}T12:00:00Z`).toLocaleDateString(loc.value, { timeZone: 'UTC', ...o })
const weekdays = computed(() => weekDays('2026-11-16').map((d) => fmt(d, { weekday: 'short' })))
const month = computed(() => props.anchor.slice(0, 7))
const grid = computed(() => monthGrid(props.anchor))
const week = computed(() => weekDays(props.anchor))
const weekBars = computed(() =>
  props.items
    .map((i) => ({ item: i, seg: segment(i, week.value) }))
    .filter((x): x is { item: CalendarItem; seg: NonNullable<ReturnType<typeof segment>> } => x.seg !== null)
    .sort((a, b) => a.seg.from - b.seg.from || b.seg.to - b.seg.from - (a.seg.to - a.seg.from)),
)
const days = computed(() => agenda(props.items, rangeOf('agenda', props.anchor).start))
const MAX = 3
</script>

<template>
  <div class="grid gap-2" data-testid="calendar" :data-view="view">
    <template v-if="view === 'month'">
      <div class="grid grid-cols-7 text-center text-xs font-medium text-muted-foreground">
        <span v-for="w in weekdays" :key="w" class="py-1">{{ w }}</span>
      </div>
      <div class="grid grid-cols-7 overflow-hidden rounded-lg border">
        <template v-for="row in grid" :key="row[0]">
          <div v-for="d in row" :key="d" class="min-h-24 border-b border-r p-1 text-xs last:border-r-0" :class="d.slice(0, 7) !== month && 'bg-muted/40 text-muted-foreground'" :data-day="d">
            <button type="button" class="mb-1 grid h-6 w-6 place-items-center rounded-full" :class="d === today && 'bg-primary font-semibold text-primary-foreground'" :aria-label="fmt(d, { day: 'numeric', month: 'long', year: 'numeric' })" @click="emit('day', d)">{{ Number(d.slice(8)) }}</button>
            <ul class="grid gap-0.5">
              <li v-for="i in itemsOn(items, d).slice(0, MAX)" :key="`${i.module}:${i.uuid}`">
                <button type="button" class="block w-full truncate rounded border px-1 text-left" :class="tone(i)" :title="i.title" @click="emit('open', i)">{{ i.title }}</button>
              </li>
              <li v-if="itemsOn(items, d).length > MAX"><button type="button" class="px-1 text-muted-foreground hover:underline" @click="emit('day', d)">{{ t('calendarView.more', { n: itemsOn(items, d).length - MAX }) }}</button></li>
            </ul>
          </div>
        </template>
      </div>
    </template>

    <template v-else-if="view === 'week'">
      <div class="grid grid-cols-7 gap-px overflow-hidden rounded-lg border bg-border text-xs">
        <div v-for="d in week" :key="d" class="bg-background p-1 text-center" :class="d === today && 'font-semibold text-primary'">{{ fmt(d, { weekday: 'short', day: 'numeric' }) }}</div>
      </div>
      <div class="grid grid-cols-7 gap-1">
        <button
          v-for="b in weekBars"
          :key="`${b.item.module}:${b.item.uuid}`"
          type="button"
          class="truncate border px-2 py-1 text-left text-xs"
          :class="[tone(b.item), b.seg.before ? 'rounded-l-none' : 'rounded-l-md', b.seg.after ? 'rounded-r-none' : 'rounded-r-md']"
          :style="{ gridColumn: `${b.seg.from + 1} / ${b.seg.to + 2}` }"
          :title="b.item.title"
          @click="emit('open', b.item)"
        >
          {{ b.item.title }}
        </button>
      </div>
      <p v-if="!weekBars.length" class="py-6 text-center text-sm text-muted-foreground">{{ t('calendarView.nothing') }}</p>
    </template>

    <template v-else>
      <ol class="grid gap-3">
        <li v-for="d in days" :key="d.day" class="grid gap-1">
          <p class="text-xs font-semibold" :class="d.day === today && 'text-primary'">{{ fmt(d.day, { weekday: 'long', day: 'numeric', month: 'long' }) }}</p>
          <button v-for="i in d.items" :key="`${i.module}:${i.uuid}`" type="button" class="flex items-center gap-2 rounded-md border px-2 py-1.5 text-left text-sm" :class="tone(i)" @click="emit('open', i)">
            <span class="min-w-0 flex-1 truncate">{{ i.title }}</span>
            <span v-if="i.end" class="shrink-0 text-xs opacity-80">{{ t('calendarView.until', { day: fmt(i.end, { day: 'numeric', month: 'short' }) }) }}</span>
          </button>
        </li>
      </ol>
      <p v-if="!days.length" class="py-6 text-center text-sm text-muted-foreground">{{ t('calendarView.nothing') }}</p>
    </template>
  </div>
</template>
