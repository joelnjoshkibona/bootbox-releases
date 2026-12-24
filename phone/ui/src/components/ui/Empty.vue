<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

/** Nothing here: an icon in a muted circle, a title, a line (phone kit Empty). The slot holds an action. */
withDefaults(defineProps<{ icon?: string; title: string; text?: string }>(), { icon: 'Inbox' })
</script>

<template>
  <div class="flex flex-col items-center px-8 py-14 text-center">
    <span class="grid h-16 w-16 place-items-center rounded-full bg-muted"><Icon :name="icon" :size="28" class="text-muted-foreground" /></span>
    <p class="mt-4 text-base font-semibold">{{ title }}</p>
    <p v-if="text" class="mt-1 text-sm text-muted-foreground">{{ text }}</p>
    <slot />
  </div>
</template>
