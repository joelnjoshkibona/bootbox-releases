<script setup lang="ts">
import { computed, nextTick, ref, watch, type HTMLAttributes } from 'vue'
import { groupNumber, plainNumber } from '@/app/lib/numbers'
import { cn } from '@/app/lib/utils'
import { useFieldControl } from '@/components/ui/field/context'

/*
 * A number the user types: a quantity, a price, an amount. Thousands are grouped while typing, so 9,999 and 99,999 are
 * not mixed up, and a number typed or pasted with commas is read right. v-model gives plain digits ('12500.5'), never
 * the commas. `decimals`: 3 by default (weights, lengths), 2 for money, 0 for whole numbers. `refuse` may say why a
 * finished number cannot be right (a barcode scanned into the field): the number from before stays, and `refused`
 * gives the words to show under the field. `bare` and `fit`: inside a stepper, no border and as wide as its number.
 */
const props = withDefaults(defineProps<{ modelValue?: string | number | null; decimals?: number; refuse?: ((value: string) => string | null | undefined) | null; fit?: boolean; bare?: boolean; id?: string; disabled?: boolean; class?: HTMLAttributes['class'] }>(), { modelValue: '', decimals: 3, refuse: null })
const emit = defineEmits<{ 'update:modelValue': [value: string]; commit: [value: string]; refused: [why: string] }>()
const field = useFieldControl({ id: () => props.id })

const show = (v: unknown) => groupNumber(v, props.decimals)
const text = ref(show(props.modelValue))
let before = plainNumber(props.modelValue)
/** The last value given: when it comes back it is the user's own typing ('12.'), so the text stays as it is. */
let mine: string | null = null
watch(
  () => props.modelValue,
  (v) => {
    if (String(v ?? '') !== mine) text.value = show(v)
  },
)
function give(v: string) {
  mine = v
  emit('update:modelValue', v)
}
/** The caret stays after the digit it was after, whatever commas appear before it. */
function type(e: Event) {
  const el = e.target as HTMLInputElement
  let left = el.value.slice(el.selectionStart ?? el.value.length).replace(/,/g, '').length
  text.value = show(el.value)
  give(plainNumber(text.value))
  el.value = text.value
  let i = el.value.length
  while (i > 0 && left > 0) if (el.value[--i] !== ',') left--
  el.setSelectionRange(i, i)
}
function leave(e: Event) {
  const el = e.target as HTMLInputElement
  const v = plainNumber(text.value)
  const why = v && props.refuse ? props.refuse(v) : ''
  if (why) {
    give(before)
    text.value = el.value = show(before)
    emit('refused', why)
    return
  }
  emit('commit', v)
  void nextTick(() => {
    mine = null
    text.value = el.value = show(props.modelValue)
    before = plainNumber(props.modelValue)
  })
}
function focus(e: FocusEvent) {
  before = plainNumber(props.modelValue)
  ;(e.target as HTMLInputElement).select()
}
const width = computed(() => (props.fit ? { width: `max(4rem, calc(${text.value.length}ch + 1.5rem))` } : undefined))
</script>

<template>
  <input :id="field.id.value" :aria-invalid="field.invalid.value" :aria-describedby="field.describedBy.value" type="text" :inputmode="decimals ? 'decimal' : 'numeric'" autocomplete="off" :value="text" :disabled="disabled" :style="width" :class="cn('tabular-nums disabled:cursor-not-allowed disabled:opacity-50', bare ? 'border-x border-input bg-transparent text-center text-sm font-semibold outline-none focus-visible:bg-accent' : 'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring', $props.class)" @input="type" @change="leave" @focus="focus" />
</template>
