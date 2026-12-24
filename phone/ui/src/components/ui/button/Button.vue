<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { cn } from '@/app/lib/utils'
import { buttonVariants, type ButtonVariants } from '@/components/ui/button'

withDefaults(defineProps<{ variant?: ButtonVariants['variant']; size?: ButtonVariants['size']; type?: 'button' | 'submit'; disabled?: boolean; class?: HTMLAttributes['class'] }>(), {
  variant: 'default',
  size: 'default',
  type: 'button',
})
defineEmits<{ click: [event: MouseEvent] }>()
</script>

<template>
  <button :type="type" :class="cn(buttonVariants({ variant, size }), $props.class)" :disabled="disabled" @click="$emit('click', $event)"><slot /></button>
</template>
