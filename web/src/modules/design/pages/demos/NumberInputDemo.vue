<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Field } from '@/components/ui/field'
import { Icon } from '@/components/ui/icon'
import { NumberInput } from '@/components/ui/number-input'
import { ref } from 'vue'

const value = ref('12500')
const error = ref('')
const refuse = (v: string) => (v.split('.')[0].length > 9 ? 'That is a barcode, not a quantity.' : '')
const step = (n: number) => (value.value = String(Math.max(0, Number(value.value) + n)))
</script>

<template>
  <div class="grid max-w-md gap-3 sm:grid-cols-2">
    <Field id="number-demo" label="Quantity" :error="error" :help="`Saved as ${value}`"><NumberInput v-model="value" :refuse="refuse" @commit="error = ''" @refused="(why) => (error = why)" /></Field>
    <div class="grid content-start justify-items-start gap-1.5">
      <span class="text-sm font-medium">In a stepper</span>
      <div class="inline-flex h-11 items-stretch overflow-hidden rounded-md border sm:h-9">
        <Button variant="ghost" size="icon" class="!h-full rounded-none" aria-label="One less" @click="step(-1)"><Icon name="Minus" :size="14" /></Button>
        <NumberInput v-model="value" bare fit aria-label="Quantity" />
        <Button variant="ghost" size="icon" class="!h-full rounded-none" aria-label="One more" @click="step(1)"><Icon name="Plus" :size="14" /></Button>
      </div>
    </div>
  </div>
</template>
