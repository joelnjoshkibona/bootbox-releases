<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'

/** Six digit boxes for a sign-in code (phone kit TwoStep): auto-advance, backspace goes back, a pasted code fills them. Emits `done` at six. */
const props = defineProps<{ modelValue: string; label: string; length?: number }>()
const emit = defineEmits<{ 'update:modelValue': [v: string]; done: [v: string] }>()
const n = props.length ?? 6
const boxes = ref<HTMLInputElement[]>([])
const digits = ref(Array.from({ length: n }, (_, i) => props.modelValue[i] ?? ''))
watch(() => props.modelValue, (v) => (digits.value = Array.from({ length: n }, (_, i) => v[i] ?? '')))
const focus = (i: number) => nextTick(() => boxes.value[Math.max(0, Math.min(n - 1, i))]?.focus())
function commit() {
  const v = digits.value.join('')
  emit('update:modelValue', v)
  if (v.length === n) emit('done', v)
}
function input(i: number, e: Event) {
  const raw = (e.target as HTMLInputElement).value.replace(/\D/g, '')
  if (raw.length > 1) {
    for (let k = 0; k < raw.length && i + k < n; k++) digits.value[i + k] = raw[k]!
    commit()
    return focus(i + raw.length)
  }
  digits.value[i] = raw
  commit()
  if (raw) focus(i + 1)
}
function key(i: number, e: KeyboardEvent) {
  if (e.key === 'Backspace' && !digits.value[i] && i > 0) {
    digits.value[i - 1] = ''
    commit()
    focus(i - 1)
  }
}
defineExpose({ focus: () => focus(0) })
</script>

<template>
  <div class="flex justify-center gap-1.5">
    <input v-for="(_, i) in digits" :key="i" ref="boxes" :value="digits[i]" inputmode="numeric" maxlength="6" autocomplete="one-time-code" :aria-label="`${label} ${i + 1}`" class="h-12 w-10 rounded-md border border-input bg-background text-center text-lg font-semibold tnum shadow-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/30" @input="input(i, $event)" @keydown="key(i, $event)" />
  </div>
</template>
