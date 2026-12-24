<script setup lang="ts">
import { intl } from '@/app/i18n'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

// The calendar card inside DatePicker's popover / phone modal: ‹ · Month ▾ · Year ▾ · ›, then a day
// grid (Monday first) or a 3×4 month / year grid in the same height, then Today · Clear.
const props = withDefaults(defineProps<{ modelValue?: string; min?: string; max?: string; modal?: boolean }>(), { modelValue: '', modal: false })
const emit = defineEmits<{ pick: [iso: string]; clear: [] }>()

const { t, locale } = useI18n()
const intlLocale = computed(() => (intl(locale.value)))
const isoDay = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const parse = (iso: string) => new Date(`${iso}T12:00:00`)
const fmtDay = (iso: string) => parse(iso).toLocaleDateString(intlLocale.value, { day: 'numeric', month: 'short', year: 'numeric' })
const monthNames = computed(() => Array.from({ length: 12 }, (_, m) => new Date(2026, m, 1, 12).toLocaleDateString(intlLocale.value, { month: 'long' })))
const WEEKDAYS = ['mo', 'tu', 'we', 'th', 'fr', 'sa', 'su']

const today = isoDay(new Date())
const curY = parse(today).getFullYear()
const curM = parse(today).getMonth()
const start = parse(props.modelValue || today)
const V = reactive({ y: start.getFullYear(), m: start.getMonth(), mode: 'days' as 'days' | 'months' | 'years', yStart: start.getFullYear() - (start.getFullYear() % 12), focus: props.modelValue || today })
const root = ref<HTMLElement | null>(null)

const cells = computed(() => {
  const first = new Date(V.y, V.m, 1, 12)
  const lead = (first.getDay() + 6) % 7
  return Array.from({ length: 42 }, (_, i) => {
    const d = new Date(V.y, V.m, 1 - lead + i, 12)
    return { iso: isoDay(d), day: d.getDate(), out: d.getMonth() !== V.m }
  })
})
const off = (iso: string) => (!!props.min && iso < props.min) || (!!props.max && iso > props.max)
const years = computed(() => Array.from({ length: 12 }, (_, i) => V.yStart + i))
const title = computed(() => (V.mode === 'years' ? `${V.yStart} – ${V.yStart + 11}` : ''))
const prevLabel = computed(() => (V.mode === 'days' ? t('datePicker.prevMonth') : V.mode === 'months' ? t('datePicker.prevYear') : t('datePicker.prevYears')))
const nextLabel = computed(() => (V.mode === 'days' ? t('datePicker.nextMonth') : V.mode === 'months' ? t('datePicker.nextYear') : t('datePicker.nextYears')))

function shift(n: number) {
  if (V.mode === 'days') {
    const d = new Date(V.y, V.m + n, 1, 12)
    V.y = d.getFullYear()
    V.m = d.getMonth()
  } else if (V.mode === 'months') V.y += n
  else V.yStart += 12 * n
}

function pick(iso: string) {
  if (!off(iso)) emit('pick', iso)
}

function pickMonth(m: number) {
  V.m = m
  V.mode = 'days'
}

function pickYear(y: number) {
  V.y = y
  V.mode = 'months'
}

function toggle(mode: 'months' | 'years') {
  V.mode = V.mode === mode ? 'days' : mode
  if (mode === 'years') V.yStart = V.y - (V.y % 12)
}

function focusDay() {
  nextTick(() => root.value?.querySelector<HTMLElement>('[role=grid] [tabindex="0"]')?.focus())
}

function onKey(e: KeyboardEvent) {
  if (V.mode !== 'days') return
  const step = ({ ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 } as Record<string, number>)[e.key]
  if (step) {
    e.preventDefault()
    const d = parse(V.focus)
    d.setDate(d.getDate() + step)
    V.focus = isoDay(d)
    V.y = d.getFullYear()
    V.m = d.getMonth()
    focusDay()
  }
  if (e.key === 'PageUp' || e.key === 'PageDown') {
    e.preventDefault()
    shift(e.key === 'PageUp' ? -1 : 1)
  }
  if (e.key === 'Enter' && (e.target as HTMLElement | null)?.closest('[role=grid]')) {
    e.preventDefault()
    pick(V.focus)
  }
}

/** Esc backs out of the month/year grid first; returns true when it did (the surface stays open). */
function backOut(): boolean {
  if (V.mode === 'days') return false
  V.mode = 'days'
  return true
}

onMounted(focusDay)
defineExpose({ backOut, focusDay })
</script>

<template>
  <div ref="root" :class="cn('mx-auto', modal ? 'max-w-sm' : '')" @keydown="onKey">
    <div class="flex items-center gap-1">
      <Button variant="ghost" size="icon-sm" :class="modal ? 'h-10 w-10' : ''" :aria-label="prevLabel" @click="shift(-1)"><Icon name="ChevronLeft" :size="15" /></Button>
      <div class="flex min-w-0 flex-1 items-center justify-center gap-1">
        <span v-if="V.mode === 'years'" class="text-sm font-medium tnum">{{ title }}</span>
        <template v-else>
          <button type="button" :aria-expanded="V.mode === 'months'" :aria-label="t('datePicker.month')" :class="cn('inline-flex h-8 items-center gap-1 rounded-md px-2 text-sm font-medium hover:bg-accent', modal && 'h-10', V.mode === 'months' && 'bg-accent')" @click="toggle('months')">{{ monthNames[V.m] }}<Icon name="ChevronDown" :size="13" :class="cn('text-muted-foreground transition-transform', V.mode === 'months' && 'rotate-180')" /></button>
          <button type="button" :aria-expanded="false" :aria-label="t('datePicker.year')" :class="cn('inline-flex h-8 items-center gap-1 rounded-md px-2 text-sm font-medium tnum hover:bg-accent', modal && 'h-10')" @click="toggle('years')">{{ V.y }}<Icon name="ChevronDown" :size="13" class="text-muted-foreground" /></button>
        </template>
      </div>
      <Button variant="ghost" size="icon-sm" :class="modal ? 'h-10 w-10' : ''" :aria-label="nextLabel" @click="shift(1)"><Icon name="ChevronRight" :size="15" /></Button>
    </div>
    <!-- fixed height: switching to months/years never resizes the card -->
    <div :class="modal ? 'min-h-[17.75rem]' : 'min-h-[14.5rem]'">
      <template v-if="V.mode === 'days'">
        <div class="mt-2 grid grid-cols-7 text-center text-[11px] text-muted-foreground"><span v-for="d in WEEKDAYS" :key="d" class="py-1">{{ t(`datePicker.weekdays.${d}`) }}</span></div>
        <div class="grid grid-cols-7 gap-0.5" role="grid">
          <button
            v-for="c in cells"
            :key="c.iso"
            type="button"
            :disabled="off(c.iso)"
            :tabindex="c.iso === V.focus ? 0 : -1"
            :aria-label="fmtDay(c.iso)"
            :aria-pressed="c.iso === modelValue"
            :class="cn('rounded-md text-sm tnum disabled:pointer-events-none disabled:opacity-30', modal ? 'h-10' : 'h-8', c.iso === modelValue ? 'bg-primary text-primary-foreground' : c.iso === today ? 'bg-accent font-semibold' : 'hover:bg-accent', c.out && c.iso !== modelValue ? 'text-muted-foreground/50' : '', c.iso === V.focus && c.iso !== modelValue ? 'ring-1 ring-ring' : '')"
            @click="pick(c.iso)"
          >
            {{ c.day }}
          </button>
        </div>
      </template>
      <div v-else-if="V.mode === 'months'" class="mt-2 grid grid-cols-3 gap-1.5" role="listbox" :aria-label="t('datePicker.month')">
        <button v-for="(mn, i) in monthNames" :key="mn" type="button" role="option" :aria-selected="i === V.m" :class="cn('rounded-md text-sm', modal ? 'h-12' : 'h-10', i === V.m ? 'bg-primary text-primary-foreground' : i === curM && V.y === curY ? 'bg-accent font-semibold' : 'hover:bg-accent')" @click="pickMonth(i)">{{ mn.slice(0, 3) }}</button>
      </div>
      <div v-else class="mt-2 grid grid-cols-3 gap-1.5" role="listbox" :aria-label="t('datePicker.year')">
        <button v-for="y in years" :key="y" type="button" role="option" :aria-selected="y === V.y" :class="cn('rounded-md text-sm tnum', modal ? 'h-12' : 'h-10', y === V.y ? 'bg-primary text-primary-foreground' : y === curY ? 'bg-accent font-semibold' : 'hover:bg-accent')" @click="pickYear(y)">{{ y }}</button>
      </div>
    </div>
    <div class="mt-2 flex justify-between border-t pt-2">
      <Button variant="ghost" size="sm" :class="modal ? 'h-10' : 'h-8'" @click="pick(today)">{{ t('datePicker.today') }}</Button>
      <Button variant="ghost" size="sm" :class="modal ? 'h-10' : 'h-8'" @click="emit('clear')">{{ t('datePicker.clear') }}</Button>
    </div>
  </div>
</template>
