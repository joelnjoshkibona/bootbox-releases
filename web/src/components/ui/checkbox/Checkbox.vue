<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

// `indeterminate` is the tri-state "some" (module and parent checkboxes): a minus, aria-checked="mixed".
withDefaults(defineProps<{ modelValue?: boolean; disabled?: boolean; id?: string; indeterminate?: boolean }>(), { modelValue: false })
defineEmits<{ 'update:modelValue': [value: boolean] }>()
</script>

<template>
  <button :id="id" type="button" role="checkbox" :aria-checked="indeterminate ? 'mixed' : modelValue" :disabled="disabled" class="peer grid h-4 w-4 shrink-0 place-items-center rounded-sm border border-primary shadow focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:opacity-50" :class="modelValue || indeterminate ? 'bg-primary text-primary-foreground' : ''" @click="$emit('update:modelValue', indeterminate ? true : !modelValue)">
    <Icon v-if="indeterminate" name="Minus" :size="12" :stroke-width="3" class="pointer-events-none" />
    <Icon v-else-if="modelValue" name="Check" :size="12" :stroke-width="3" class="pointer-events-none" />
  </button>
</template>
