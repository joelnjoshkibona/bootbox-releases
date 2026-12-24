<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import { cn } from '@/app/lib/utils'
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'

withDefaults(defineProps<{ open?: boolean; title: string; description?: string; side?: 'right' | 'left'; class?: HTMLAttributes['class'] }>(), { side: 'right' })
defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
</script>

<template>
  <DialogRoot :open="open" @update:open="$emit('update:open', $event)">
    <DialogPortal>
      <DialogOverlay class="fade-in fixed inset-0 z-50 bg-black/60" />
      <DialogContent :class="cn('fixed top-0 z-50 flex h-[calc(100dvh-var(--kb,0px))] w-full flex-col bg-background shadow-lg sm:max-w-lg', side === 'right' ? 'sheet-in-r right-0 border-l' : 'sheet-in-l left-0 border-r', $props.class)" style="padding-top: env(safe-area-inset-top, 0px); padding-bottom: env(safe-area-inset-bottom, 0px)">
        <DialogTitle class="sr-only">{{ title }}</DialogTitle>
        <DialogDescription class="sr-only">{{ description || title }}</DialogDescription>
        <slot />
        <DialogClose class="absolute right-2 top-2 z-10 grid h-9 w-9 place-items-center rounded-md opacity-70 hover:bg-accent hover:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" style="margin-top: env(safe-area-inset-top, 0px)" :aria-label="t('common.close')"><Icon name="X" :size="16" /></DialogClose>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
