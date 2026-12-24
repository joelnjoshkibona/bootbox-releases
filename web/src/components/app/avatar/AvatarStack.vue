<script setup lang="ts">
import { cn } from '@/app/lib/utils'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import Avatar from '@/components/app/avatar/Avatar.vue'

/**
 * Overlapping avatars with a "+n" tail (prototype: Users columns). Shows `max` (default 3); `total` is the real
 * head-count when `names` is only a page of it. An empty stack renders the dash placeholder.
 */
const props = withDefaults(defineProps<{ names: string[]; max?: number; total?: number; size?: 'xs' | 'sm' | 'md'; showCount?: boolean; class?: string }>(), { max: 3, size: 'xs' })
const { t } = useI18n()
const shown = computed(() => props.names.slice(0, props.max))
const all = computed(() => Math.max(props.total ?? 0, props.names.length))
const more = computed(() => all.value - shown.value.length)
</script>

<template>
  <div v-if="all" :class="cn('flex items-center', $props.class)" role="group" :aria-label="t('avatar.users', all)">
    <Avatar v-for="(n, i) in shown" :key="n + i" :name="n" :size="size" tone="muted" ring :class="i ? '-ml-1.5' : ''" />
    <span v-if="more > 0" class="ml-1.5 text-xs text-muted-foreground tnum">+{{ more }}</span>
    <span v-else-if="showCount" class="ml-1.5 text-xs text-muted-foreground tnum">{{ all }}</span>
  </div>
  <span v-else :class="cn('text-muted-foreground', $props.class)">–</span>
</template>
