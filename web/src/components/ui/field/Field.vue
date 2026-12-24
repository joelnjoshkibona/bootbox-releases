<script setup lang="ts">
import { computed, provide, useId } from 'vue'
import { FIELD } from '@/components/ui/field/context'

/*
 * A form field (the kit's Field): the label (with the required star), the control (the slot), the help text and the
 * error, gap-1.5 apart. With an error its control is marked aria-invalid, drawn with the destructive border, and
 * described by the message; both go when the error does. No role="alert": a refused submit focuses the first field with
 * an error (motionInvalid), which then reads its own message.
 */
const props = defineProps<{ label?: string; required?: boolean; help?: string; error?: string | string[] | null; id?: string }>()
const uid = useId()
const id = computed(() => props.id || `field-${uid}`)
const message = computed(() => (Array.isArray(props.error) ? props.error[0] : props.error) || '')
provide(FIELD, {
  get id() {
    return id.value
  },
  invalid: computed(() => !!message.value),
  describedBy: computed(() => [props.help && `${id.value}-help`, message.value && `${id.value}-err`].filter(Boolean).join(' ') || undefined),
})
</script>

<template>
  <div class="grid gap-1.5" data-field>
    <label v-if="label" :for="id" :class="['text-sm font-medium', required && 'after:ml-0.5 after:text-destructive after:content-[\'*\']']">{{ label }}</label>
    <slot :id="id" />
    <p v-if="help" :id="`${id}-help`" class="text-xs text-muted-foreground">{{ help }}</p>
    <p v-if="message" :id="`${id}-err`" class="text-xs text-destructive">{{ message }}</p>
  </div>
</template>
