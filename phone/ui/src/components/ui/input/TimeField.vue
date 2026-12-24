<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { cn } from '@/app/lib/utils'

/*
 * A clock time, "HH:MM" (COMPONENTS TimeField): the browser's own time input with the Input's look, so phones get their
 * native wheel and desktops the hour / minute fields (prototype Input type="time": a closing time, quiet hours, send at).
 * `step` 3600 asks for whole hours (an organization's quiet hours).
 */
withDefaults(defineProps<{ modelValue?: string; id?: string; step?: number; disabled?: boolean; class?: HTMLAttributes['class'] }>(), { modelValue: '', step: 60 })
defineEmits<{ 'update:modelValue': [value: string] }>()
</script>

<template>
  <input :id="id" type="time" :step="step" :value="modelValue" :disabled="disabled" :class="cn('flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50 dark:[color-scheme:dark]', $props.class)" @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value)" />
</template>
