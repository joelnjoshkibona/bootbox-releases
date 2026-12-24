<script setup lang="ts">
import { computed } from 'vue'
import type { FormContext } from '@/app/forms'
import Label from '@/components/ui/Label.vue'
import LockedField from '@/components/ui/LockedField.vue'
/**
 * One field of a sheet, drawn as its form's settings say (src/app/forms.ts): locked, its value and a lock; hidden, not
 * drawn; disabled, grayed with why under it; else the field itself (the slot), under its label.
 */
const props = defineProps<{ name: string; label: string; context?: FormContext | null }>()
const locked = computed(() => props.context?.locked[props.name])
const hidden = computed(() => !!props.context?.hidden[props.name])
const why = computed(() => props.context?.disable[props.name])
</script>

<template>
  <div v-if="!hidden" :data-field="name">
    <Label>{{ label }}</Label>
    <LockedField v-if="locked" :label="label" :value="locked.label" />
    <template v-else-if="why">
      <div class="pointer-events-none opacity-60" aria-disabled="true"><slot /></div>
      <p class="mt-1 text-xs text-muted-foreground" data-disabled-why>{{ why }}</p>
    </template>
    <slot v-else />
  </div>
</template>
