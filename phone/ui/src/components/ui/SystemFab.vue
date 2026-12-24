<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

/** The round add button at the bottom right of a list (prototype Fab: 48px). */
withDefaults(defineProps<{ icon?: string; label: string }>(), { icon: 'Plus' })
</script>

<template>
  <button type="button" class="press absolute right-4 z-30 grid h-12 w-12 place-items-center rounded-full bg-primary text-primary-foreground shadow-lg" :style="{ bottom: 'calc(16px + var(--sa-bottom, 0px))' }" :aria-label="label"><Icon :name="icon" :size="20" /></button>
</template>
