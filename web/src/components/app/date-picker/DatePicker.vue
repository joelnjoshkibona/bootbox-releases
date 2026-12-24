<script setup lang="ts">
import { intl } from '@/app/i18n'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'
import { useFieldControl } from '@/components/ui/field/context'
import { DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle, PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import DateCalendar from '@/components/app/date-picker/DateCalendar.vue'

// No native date input (rules). Month and year switchers live inside the calendar card.
// Popover (288px, portalled, collisionPadding 8) on desktop; bottom-sheet modal on phones.
const props = withDefaults(defineProps<{ modelValue?: string; label?: string; placeholder?: string; min?: string; max?: string; size?: 'default' | 'sm'; align?: 'start' | 'end' }>(), {
  modelValue: '',
  size: 'default',
  align: 'start',
})
const field = useFieldControl()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const { t, locale } = useI18n()
const fmtDay = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' })
const placeholderText = computed(() => props.placeholder ?? t('datePicker.placeholder'))

const pop = ref(false)
const modal = ref(false)
const calendar = ref<InstanceType<typeof DateCalendar> | null>(null)

const isPhone = () => typeof window !== 'undefined' && !!window.matchMedia?.('(max-width: 639px)').matches

function onPopOpen(v: boolean) {
  if (!v) return close()
  if (isPhone()) modal.value = true
  else pop.value = true
}

function close() {
  pop.value = false
  modal.value = false
}

function pick(iso: string) {
  emit('update:modelValue', iso)
  close()
}

function clear() {
  emit('update:modelValue', '')
  close()
}

// Esc backs out of the month/year grid before it closes the surface.
function onEscape(e: KeyboardEvent) {
  if (calendar.value?.backOut()) e.preventDefault()
}

function onAutoFocus(e: Event) {
  e.preventDefault()
  calendar.value?.focusDay()
}
</script>

<template>
  <div class="relative">
    <PopoverRoot :open="pop" @update:open="onPopOpen">
      <PopoverTrigger as-child>
        <button :id="field.id.value" type="button" :aria-invalid="field.invalid.value" :aria-describedby="field.describedBy.value" :aria-expanded="pop || modal" aria-haspopup="dialog" :aria-label="(label ? label + ': ' : '') + (modelValue ? fmtDay(modelValue) : placeholderText)" :class="cn('flex w-full items-center gap-2 whitespace-nowrap rounded-md border border-input bg-transparent px-3 text-left text-sm shadow-sm focus:outline-none focus-visible:ring-1 focus-visible:ring-ring', size === 'sm' ? 'h-8 text-xs' : 'h-9')">
          <Icon name="CalendarDays" :size="15" class="shrink-0 text-muted-foreground" />
          <span :class="cn('flex-1 truncate', !modelValue && 'text-muted-foreground')">{{ modelValue ? fmtDay(modelValue) : placeholderText }}</span>
          <span v-if="modelValue" role="button" tabindex="0" :aria-label="t('datePicker.clearDate')" class="-my-1 -mr-1.5 grid h-7 w-7 place-items-center rounded text-muted-foreground hover:bg-accent hover:text-foreground" @click.stop="emit('update:modelValue', '')" @keydown.enter.stop.prevent="emit('update:modelValue', '')"><Icon name="X" :size="14" /></span>
        </button>
      </PopoverTrigger>
      <PopoverPortal>
        <PopoverContent :align="align" :side-offset="4" :collision-padding="8" role="dialog" :aria-label="t('datePicker.choose')" class="pop z-[95] w-[18rem] rounded-lg border bg-popover p-3 text-popover-foreground shadow-lg" @open-auto-focus="onAutoFocus" @escape-key-down="onEscape">
          <DateCalendar ref="calendar" :model-value="modelValue" :min="min" :max="max" @pick="pick" @clear="clear" />
        </PopoverContent>
      </PopoverPortal>
    </PopoverRoot>
    <DialogRoot :open="modal" @update:open="(v) => !v && close()">
      <DialogPortal>
        <DialogOverlay class="fade-in fixed inset-0 z-[95] bg-black/70" />
        <DialogContent class="pop fixed inset-x-0 bottom-0 z-[96] rounded-t-xl border bg-popover p-4 pb-[calc(1rem+env(safe-area-inset-bottom,0px))] text-popover-foreground shadow-lg" @open-auto-focus="onAutoFocus" @escape-key-down="onEscape">
          <div class="mb-3 flex items-center justify-between">
            <DialogTitle as="p" class="font-semibold">{{ label || t('datePicker.selectDate') }}</DialogTitle>
            <Button variant="ghost" size="icon-sm" class="h-10 w-10" :aria-label="t('datePicker.close')" @click="close"><Icon name="X" :size="16" /></Button>
          </div>
          <DialogDescription class="sr-only">{{ t('datePicker.choose') }}</DialogDescription>
          <DateCalendar ref="calendar" modal :model-value="modelValue" :min="min" :max="max" @pick="pick" @clear="clear" />
        </DialogContent>
      </DialogPortal>
    </DialogRoot>
  </div>
</template>
