<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

/**
 * A row of a settings card (prototype SetRow): a muted icon tile, a title with an optional line under it, then a value, a
 * chevron or whatever the slot holds (a switch, a button). `plain` draws it as a div for a row that has its own buttons.
 */
withDefaults(defineProps<{ icon: string; title: string; sub?: string; value?: string; danger?: boolean; noChev?: boolean; plain?: boolean }>(), {})
</script>

<template>
  <component :is="plain ? 'div' : 'button'" :type="plain ? undefined : 'button'" :class="[plain ? '' : 'press', 'flex min-h-[48px] w-full items-center gap-3.5 px-4 py-2.5 text-left', danger ? 'text-destructive' : '']">
    <span :class="['grid h-9 w-9 shrink-0 place-items-center rounded-lg', danger ? 'bg-destructive/10' : 'bg-muted']"><Icon :name="icon" :size="18" :class="danger ? '' : 'text-muted-foreground'" /></span>
    <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ title }}</span><span v-if="sub" class="block break-words text-xs text-muted-foreground">{{ sub }}</span></span>
    <slot><span v-if="value" class="text-sm text-muted-foreground">{{ value }}</span><Icon v-if="!noChev && !danger && !plain" name="ChevronRight" :size="18" class="text-muted-foreground/60" /></slot>
  </component>
</template>
