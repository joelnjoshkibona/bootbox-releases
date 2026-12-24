<script setup lang="ts">
import { computed } from 'vue'
import { accentOf } from '@/components/app/accent-swatches/accents'
import type { Org } from '@/components/app/org-switcher/types'

const props = withDefaults(defineProps<{ org: Pick<Org, 'name' | 'initial' | 'accent'>; size?: 'sm' | 'md' | 'lg' }>(), { size: 'md' })

const accent = computed(() => accentOf(props.org.accent))
const initial = computed(() => props.org.initial || props.org.name.trim().charAt(0).toUpperCase())
</script>

<template>
  <span :class="['form-theme grid shrink-0 place-items-center rounded-md bg-fa font-bold text-fa-fg', size === 'sm' ? 'h-6 w-6 text-[11px]' : size === 'lg' ? 'h-10 w-10 text-base' : 'h-8 w-8 text-sm']" :style="{ '--fa-l': accent.l, '--fa-d': accent.d }">{{ initial }}</span>
</template>
