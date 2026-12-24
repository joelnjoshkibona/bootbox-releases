<script setup lang="ts">
import { cn } from '@/app/lib/utils'
import { computed } from 'vue'
import { autoTone, initialsOf } from '@/components/app/avatar/initials'

/**
 * Initials avatar (prototype: role holders, members, location users). Sizes xs 24 · sm 28 · md 32 (default) · lg 40.
 * `tone`: primary (tinted brand, default), muted (stacks), auto (stable tint from the name). Decorative unless `label`
 * is given.
 */
const props = withDefaults(defineProps<{ name: string; size?: 'xs' | 'sm' | 'md' | 'lg'; tone?: 'primary' | 'muted' | 'auto'; ring?: boolean; label?: string; class?: string }>(), { size: 'md', tone: 'primary' })
const SIZE = { xs: 'h-6 w-6 text-[9px]', sm: 'h-7 w-7 text-[10px]', md: 'h-8 w-8 text-[11px]', lg: 'h-10 w-10 text-sm' } as const
const toneClass = computed(() => (props.tone === 'muted' ? 'bg-muted' : props.tone === 'auto' ? autoTone(props.name) : 'bg-primary/10 text-primary'))
</script>

<template>
  <span :class="cn('grid shrink-0 place-items-center rounded-full font-semibold uppercase', SIZE[size], toneClass, ring && 'ring-2 ring-card', $props.class)" :title="label ?? name" :role="label ? 'img' : undefined" :aria-label="label" :aria-hidden="label ? undefined : true">{{ initialsOf(name) }}</span>
</template>
