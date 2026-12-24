<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { cn } from '@/app/lib/utils'

const VARIANTS = {
  default: 'border-transparent bg-primary text-primary-foreground shadow',
  secondary: 'border-transparent bg-secondary text-secondary-foreground',
  outline: 'text-foreground',
  destructive: 'border-transparent bg-destructive text-destructive-foreground',
  warning: 'border-transparent bg-warning/15 text-warning',
  success: 'border-transparent bg-success/15 text-success',
} as const

withDefaults(defineProps<{ variant?: keyof typeof VARIANTS; class?: HTMLAttributes['class'] }>(), { variant: 'default' })
</script>

<template>
  <span :class="cn('inline-flex items-center gap-1 whitespace-nowrap rounded-md border px-2 py-0.5 text-xs font-semibold transition-colors', VARIANTS[variant], $props.class)"><slot /></span>
</template>
