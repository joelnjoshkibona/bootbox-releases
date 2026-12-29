<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

/* A row's tick box while batch mode is on: the row's control for the keyboard and for screen readers. */
defineProps<{ on: boolean; label: string }>()
const emit = defineEmits<{ tick: [e: Event] }>()
</script>

<template>
  <span role="checkbox" tabindex="0" :aria-checked="on" :aria-label="label" :class="['grid h-5 w-5 shrink-0 place-items-center rounded border outline-none focus-visible:ring-2 focus-visible:ring-ring', on ? 'border-primary bg-primary text-primary-foreground' : 'border-input bg-background']" data-tick @keydown.enter.self="emit('tick', $event)" @keydown.space.self.prevent="emit('tick', $event)"><Icon v-if="on" name="Check" :size="13" /></span>
</template>
