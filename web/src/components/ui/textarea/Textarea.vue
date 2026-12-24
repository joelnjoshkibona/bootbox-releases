<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { cn } from '@/app/lib/utils'
import { useFieldControl } from '@/components/ui/field/context'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

// With `max` a counter ("120 / 5000") sits under the field and turns red past the limit, with the excess in words (like
// RichText); the field never cuts what is typed or pasted. Characters are counted as the server counts them.
defineOptions({ inheritAttrs: false })
const props = withDefaults(defineProps<{ modelValue?: string; rows?: number; id?: string; max?: number; class?: HTMLAttributes['class'] }>(), { rows: 3 })
defineEmits<{ 'update:modelValue': [value: string] }>()

const { t } = useI18n()
const count = computed(() => Array.from(props.modelValue ?? '').length)
const over = computed(() => !!props.max && count.value > props.max)
const field = useFieldControl({ id: () => props.id, invalid: () => over.value })
</script>

<template>
  <textarea :id="field.id.value" :rows="rows" :value="modelValue" :aria-invalid="field.invalid.value" :aria-describedby="field.describedBy.value" :class="cn('flex min-h-[60px] w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:opacity-50', over && 'border-destructive', $props.class)" v-bind="$attrs" @input="$emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)"></textarea>
  <div v-if="max" class="mt-1.5 flex items-start justify-between gap-3 text-[11px] tnum">
    <p v-if="over" class="text-xs text-destructive" role="alert">{{ t('textarea.tooLong', { n: count - (max ?? 0) }) }}</p>
    <span v-else></span>
    <span :class="cn('shrink-0', over ? 'text-destructive' : 'text-muted-foreground')" data-testid="textarea-count">{{ count }} / {{ max }}</span>
  </div>
</template>
