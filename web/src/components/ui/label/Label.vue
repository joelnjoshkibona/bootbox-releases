<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { cn } from '@/app/lib/utils'

defineProps<{ for?: string; required?: boolean; class?: HTMLAttributes['class'] }>()
</script>

<template>
  <!-- Required fields use a CSS asterisk, never a typed one. -->
  <label :for="$props.for" :class="cn('text-sm font-medium leading-none peer-disabled:cursor-not-allowed peer-disabled:opacity-70', required && `after:ml-0.5 after:text-destructive after:content-['*']`, $props.class)"><slot /></label>
</template>
