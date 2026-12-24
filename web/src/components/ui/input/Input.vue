<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { cn } from '@/app/lib/utils'
import { useFieldControl } from '@/components/ui/field/context'

const props = withDefaults(defineProps<{ modelValue?: string | number; type?: 'text' | 'email' | 'tel' | 'number' | 'password' | 'search'; id?: string; class?: HTMLAttributes['class'] }>(), { type: 'text' })
defineEmits<{ 'update:modelValue': [value: string] }>()
// Inside a Field it takes the Field's id, aria-invalid and aria-describedby
const field = useFieldControl({ id: () => props.id })
</script>

<template>
  <input :id="field.id.value" :aria-invalid="field.invalid.value" :aria-describedby="field.describedBy.value" :type="type" :value="modelValue" :class="cn('flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50', $props.class)" @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value)" />
</template>
