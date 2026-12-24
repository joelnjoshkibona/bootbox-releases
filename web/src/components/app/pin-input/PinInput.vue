<script setup lang="ts">
import { cn } from '@/app/lib/utils'
import { nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

// One box per digit: auto-advance, backspace goes back, paste fills all, `complete` on the last digit.
// Variants: respondent email code (form accent) and admin 2FA (primary). Never stored in drafts.
const props = withDefaults(defineProps<{ modelValue?: string; length?: number; variant?: 'primary' | 'form'; invalid?: boolean; disabled?: boolean; spread?: boolean }>(), {
  modelValue: '',
  length: 6,
  variant: 'primary',
})
const emit = defineEmits<{ 'update:modelValue': [value: string]; complete: [value: string] }>()

const { t } = useI18n()
const boxes = ref<Array<HTMLInputElement | null>>([])
const code = ref<string[]>([])

function seed(v: string) {
  const digits = v.replace(/\D/g, '')
  code.value = Array.from({ length: props.length }, (_, i) => digits[i] ?? '')
}
seed(props.modelValue)
watch(
  () => [props.modelValue, props.length] as const,
  ([v]) => {
    if (v !== code.value.join('') || code.value.length !== props.length) seed(v)
  },
)

function focus(i: number) {
  nextTick(() => boxes.value[i]?.focus())
}

function commit() {
  const v = code.value.join('')
  emit('update:modelValue', v)
  if (code.value.every(Boolean)) emit('complete', v)
}

function fill(v: string) {
  v.slice(0, props.length)
    .split('')
    .forEach((d, k) => (code.value[k] = d))
  focus(Math.min(props.length - 1, v.length))
  commit()
}

function onInput(e: Event, i: number) {
  const el = e.target as HTMLInputElement
  const v = el.value.replace(/\D/g, '')
  if (v.length > 1) {
    fill(v) // one-time-code autofill or a paste into a single box
    return
  }
  code.value[i] = v
  el.value = v
  if (v && i < props.length - 1) focus(i + 1)
  commit()
}

function onKey(e: KeyboardEvent, i: number) {
  if (e.key === 'Backspace' && !code.value[i] && i > 0) {
    code.value[i - 1] = ''
    focus(i - 1)
    commit()
  }
  if (e.key === 'ArrowLeft' && i > 0) focus(i - 1)
  if (e.key === 'ArrowRight' && i < props.length - 1) focus(i + 1)
}

function onPaste(e: ClipboardEvent) {
  e.preventDefault()
  fill((e.clipboardData?.getData('text') ?? '').replace(/\D/g, ''))
}

defineExpose({ focus })
</script>

<template>
  <div :class="spread ? 'flex justify-between gap-1.5' : 'flex justify-between gap-1.5 sm:justify-start sm:gap-2'" data-pin-input @paste="onPaste">
    <template v-for="(d, i) in code" :key="i">
      <input
        :ref="(el) => (boxes[i] = el as HTMLInputElement | null)"
        :value="d"
        inputmode="numeric"
        :autocomplete="i === 0 ? 'one-time-code' : 'off'"
        :maxlength="length"
        :aria-label="t('pinInput.digit', { n: i + 1 })"
        :disabled="disabled"
        :class="cn('h-12 rounded-md border bg-background text-center text-lg font-semibold tnum shadow-sm outline-none transition-all focus:ring-2 disabled:opacity-50', spread ? 'w-12' : 'w-11 sm:w-12', variant === 'form' ? 'focus:border-fa focus:ring-fa/30' : 'focus:border-primary focus:ring-primary/30', invalid ? 'border-destructive' : 'border-input')"
        @input="onInput($event, i)"
        @keydown="onKey($event, i)"
        @focus="($event.target as HTMLInputElement).select()"
      />
      <span v-if="!spread && length % 2 === 0 && length >= 4 && i === length / 2 - 1" class="hidden self-center text-muted-foreground sm:block" aria-hidden="true">–</span>
    </template>
  </div>
</template>
