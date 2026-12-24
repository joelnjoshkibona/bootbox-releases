<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

/** A heading on Home with an optional link to the whole list (prototype Section). */
defineProps<{ title: string; link?: string }>()
defineEmits<{ link: [] }>()
</script>

<template>
  <div class="mb-2 mt-6 flex items-center justify-between px-1">
    <h2 class="text-base font-semibold">{{ title }}</h2>
    <button v-if="link" type="button" class="press -mr-2 flex h-8 items-center gap-0.5 rounded-lg px-2 text-sm font-medium text-primary" @click="$emit('link')">{{ link }}<Icon name="ChevronRight" :size="16" /></button>
  </div>
</template>
