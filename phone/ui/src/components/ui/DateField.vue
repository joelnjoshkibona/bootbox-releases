<script setup lang="ts">
import { intl } from '@/app/i18n'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import { INPUT } from '@/app/lib/systemInput'
import Sheet from '@/components/ui/Sheet.vue'

/**
 * A date: a field-styled button showing the date in the user's locale, and a sheet with a month grid (today
 * ringed, the chosen one filled), Today, and Clear when it may be empty. The value is YYYY-MM-DD. Never a native picker.
 */
const props = withDefaults(defineProps<{ modelValue: string | null | undefined; label: string; placeholder?: string; nullable?: boolean; testid?: string }>(), { placeholder: '', nullable: false, testid: undefined })
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>()
const { t, locale } = useI18n()
const open = ref(false)

const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const parse = (v: string | null | undefined) => (v && /^\d{4}-\d{2}-\d{2}/.test(v) ? new Date(Number(v.slice(0, 4)), Number(v.slice(5, 7)) - 1, Number(v.slice(8, 10))) : null)
const today = iso(new Date())
const lang = computed(() => (intl(locale.value)))
const shown = computed(() => {
  const d = parse(props.modelValue)
  return d ? d.toLocaleDateString(lang.value, { day: 'numeric', month: 'short', year: 'numeric' }) : ''
})

const month = ref(new Date())
watch(open, (o) => {
  if (!o) return
  const d = parse(props.modelValue) ?? new Date()
  month.value = new Date(d.getFullYear(), d.getMonth(), 1)
})
const title = computed(() => month.value.toLocaleDateString(lang.value, { month: 'long', year: 'numeric' }))
/** Monday first; the weekday initials in the user's language. */
const weekdays = computed(() => Array.from({ length: 7 }, (_, i) => new Date(2024, 0, 1 + i).toLocaleDateString(lang.value, { weekday: 'narrow' })))
const cells = computed(() => {
  const first = new Date(month.value.getFullYear(), month.value.getMonth(), 1)
  const lead = (first.getDay() + 6) % 7
  const days = new Date(month.value.getFullYear(), month.value.getMonth() + 1, 0).getDate()
  return [...Array(lead).fill(null), ...Array.from({ length: days }, (_, i) => iso(new Date(first.getFullYear(), first.getMonth(), i + 1)))] as (string | null)[]
})
const step = (n: number) => (month.value = new Date(month.value.getFullYear(), month.value.getMonth() + n, 1))
function pick(value: string | null) {
  emit('update:modelValue', value)
  open.value = false
}
</script>

<template>
  <button type="button" :class="[INPUT, 'press flex !h-auto min-h-9 items-center justify-between gap-2 py-1.5 text-left']" :aria-label="label" :data-testid="testid" @click="open = true">
    <span :class="['min-w-0 break-words', !shown && 'text-muted-foreground']">{{ shown || placeholder || t('pickers.choose') }}</span>
    <Icon name="Calendar" :size="16" class="shrink-0 text-muted-foreground" />
  </button>
  <Sheet :open="open" :title="label" @close="open = false">
    <div class="px-4 pb-4" data-testid="date-sheet">
      <div class="mb-2 flex items-center justify-between">
        <button type="button" class="press grid h-9 w-9 place-items-center rounded-md" :aria-label="t('pickers.prevMonth')" @click="step(-1)"><Icon name="ChevronLeft" :size="18" /></button>
        <span class="text-sm font-semibold" data-testid="date-sheet-month">{{ title }}</span>
        <button type="button" class="press grid h-9 w-9 place-items-center rounded-md" :aria-label="t('pickers.nextMonth')" @click="step(1)"><Icon name="ChevronRight" :size="18" /></button>
      </div>
      <div class="grid grid-cols-7 gap-1 text-center text-[11px] text-muted-foreground"><span v-for="(w, i) in weekdays" :key="i">{{ w }}</span></div>
      <div class="mt-1 grid grid-cols-7 gap-1">
        <template v-for="(d, i) in cells" :key="i">
          <span v-if="!d"></span>
          <button v-else type="button" :data-date="d" :aria-pressed="d === modelValue" :class="['press grid h-9 place-items-center rounded-md text-sm tnum', d === modelValue ? 'bg-primary text-primary-foreground' : d === today ? 'ring-1 ring-primary' : '']" @click="pick(d)">{{ Number(d.slice(8)) }}</button>
        </template>
      </div>
      <div class="mt-3 flex justify-between text-sm">
        <button type="button" class="press text-primary" @click="pick(today)">{{ t('pickers.today') }}</button>
        <button v-if="nullable && modelValue" type="button" class="press text-muted-foreground" @click="pick(null)">{{ t('pickers.clear') }}</button>
      </div>
    </div>
  </Sheet>
</template>
