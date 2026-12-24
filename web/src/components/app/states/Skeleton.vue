<script setup lang="ts">
import { cn } from '@/app/lib/utils'

// Loading placeholder (prototype): muted fill, pulse; give it the size and radius of the real element.
defineProps<{ class?: string }>()
</script>

<template>
  <div aria-hidden="true" :class="cn('animate-pulse rounded bg-muted', $props.class)"></div>
</template>
