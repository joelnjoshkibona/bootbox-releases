<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { computed } from 'vue'

/*
 * One sidebar row (prototype SideNav markup). Specs: 36px tall, 10px x padding, 10px icon gap,
 * 16px icon; sub-items 32px with a 15px icon; active = accent fill + 500 weight.
 *
 *   link     top-level link (count on the right)
 *   section  item under an always-open section heading
 *   panel    item inside a pushed panel (staggers in, optional warning badge)
 *   sub      dropdown child (32px)
 *   dropdown parent that expands in place (chevron rotates)
 *   push     parent that pushes a panel (chevron right)
 *   footer   bottom rows (Help and guides, Design system)
 */
export type SidebarItemVariant = 'link' | 'section' | 'panel' | 'sub' | 'dropdown' | 'push' | 'footer'

const props = withDefaults(
  defineProps<{
    icon?: string
    label: string
    variant?: SidebarItemVariant
    active?: boolean
    count?: number | string | null
    badge?: number | string | null
    /** dropdown: open state (chevron rotated, aria-expanded). */
    expanded?: boolean
    /** dropdown: rotate the chevron with a transition (off when the menu's animation is none). */
    animated?: boolean
    /** panel items: stagger delay in ms. */
    delay?: number
  }>(),
  { variant: 'link', animated: true },
)
defineEmits<{ click: [event: MouseEvent] }>()

const idle = 'text-muted-foreground hover:bg-accent hover:text-foreground'
const on = 'bg-accent font-medium text-foreground'

const cls = computed(() => {
  const v = props.variant
  if (v === 'sub') return ['nav-sub mt-0.5 flex min-h-8 w-full items-center gap-2.5 rounded-md px-2.5 py-1 text-sm leading-5', props.active ? on : idle]
  if (v === 'dropdown' || v === 'push') {
    return ['flex h-9 shrink-0 items-center gap-2.5 rounded-md px-2.5 text-sm', props.active ? 'font-medium text-foreground' : idle, props.active && v === 'push' ? 'bg-accent' : '']
  }
  if (v === 'footer') return ['flex h-9 w-full items-center gap-2.5 rounded-md px-2.5 text-sm', props.active ? on : idle]
  return [v === 'panel' ? 'nav-item ' : '', 'flex h-9 shrink-0 items-center gap-2.5 rounded-md px-2.5 text-sm', props.active ? on : idle]
})
const iconSize = computed(() => (props.variant === 'sub' ? 15 : 16))
</script>

<template>
  <button type="button" :class="cls" :aria-expanded="variant === 'dropdown' ? expanded : undefined" :aria-current="active && variant !== 'dropdown' && variant !== 'push' ? 'page' : undefined" :style="variant === 'panel' || variant === 'sub' ? { animationDelay: `${delay ?? 0}ms` } : undefined" @click="$emit('click', $event)">
    <Icon v-if="icon" :name="icon" :size="iconSize" />
    <template v-if="variant === 'footer'">{{ label }}</template>
    <span v-else class="flex-1 text-left">{{ label }}</span>
    <span v-if="badge != null && badge !== ''" class="rounded-full bg-warning/15 px-1.5 text-[11px] font-medium text-warning tnum">{{ badge }}</span>
    <span v-else-if="count != null && count !== '' && count !== 0" class="text-xs tnum text-muted-foreground">{{ count }}</span>
    <Icon v-if="variant === 'dropdown'" name="ChevronDown" :size="15" :class="['text-muted-foreground', animated ? 'transition-transform duration-200' : '', expanded ? 'rotate-180' : '']" />
    <Icon v-else-if="variant === 'push'" name="ChevronRight" :size="15" class="text-muted-foreground" />
  </button>
</template>
