<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

/** A titled card on a record page (phone kit Card): an optional icon and title, the body inside. */
defineProps<{ title?: string; icon?: string }>()
</script>

<template>
  <section class="rise rounded-xl border bg-card">
    <h3 v-if="title" class="flex items-center gap-2 px-4 pt-3.5 text-sm font-semibold"><Icon v-if="icon" :name="icon" :size="17" class="text-muted-foreground" />{{ title }}</h3>
    <div class="px-4 pb-2"><slot /></div>
  </section>
</template>
