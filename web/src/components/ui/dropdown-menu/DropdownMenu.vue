<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuPortal, DropdownMenuRoot, DropdownMenuSeparator, DropdownMenuTrigger } from 'reka-ui'

export interface MenuItem {
  id?: string
  label?: string
  icon?: string
  destructive?: boolean
  checked?: boolean
  separator?: boolean
  disabled?: boolean
  /** A muted line under the label: why a disabled item cannot be chosen. */
  hint?: string
  shortcut?: string
}

// Portalled with collisionPadding 8, so it never clips inside tables or dialogs.
withDefaults(defineProps<{ items?: MenuItem[]; align?: 'start' | 'end'; label?: string }>(), { items: () => [], align: 'end' })
defineEmits<{ select: [item: MenuItem] }>()
</script>

<template>
  <DropdownMenuRoot :modal="false">
    <DropdownMenuTrigger as-child><slot name="trigger" /></DropdownMenuTrigger>
    <DropdownMenuPortal>
      <DropdownMenuContent :align="align" :side-offset="4" :collision-padding="8" class="pop z-[95] min-w-[13rem] overflow-hidden rounded-md border bg-popover p-1 text-popover-foreground shadow-md">
        <DropdownMenuLabel v-if="label" class="px-2 py-1.5 text-sm font-semibold">{{ label }}</DropdownMenuLabel>
        <template v-for="(it, i) in items" :key="it.id ?? i">
          <DropdownMenuSeparator v-if="it.separator" class="-mx-1 my-1 h-px bg-border" />
          <DropdownMenuItem v-else :disabled="it.disabled" :class="['relative flex w-full cursor-default select-none items-center gap-2 rounded-sm px-2 py-1.5 text-left text-sm outline-none data-[disabled]:pointer-events-none data-[highlighted]:bg-accent data-[disabled]:opacity-50', it.destructive ? 'text-destructive' : '']" @select="$emit('select', it)">
            <Icon v-if="it.icon" :name="it.icon" :class="['opacity-70', it.hint && 'mt-0.5 self-start']" />
            <span class="flex-1">{{ it.label }}<span v-if="it.hint" class="block max-w-[16rem] text-xs text-muted-foreground">{{ it.hint }}</span></span>
            <Icon v-if="it.checked" name="Check" :size="14" />
            <span v-if="it.shortcut" class="ml-auto text-xs tracking-widest opacity-60">{{ it.shortcut }}</span>
          </DropdownMenuItem>
        </template>
      </DropdownMenuContent>
    </DropdownMenuPortal>
  </DropdownMenuRoot>
</template>
