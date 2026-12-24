<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import { cn } from '@/app/lib/utils'
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'

const SIZES = { sm: 'sm:max-w-sm', md: 'sm:max-w-lg', lg: 'sm:max-w-2xl', '3xl': 'sm:max-w-3xl' } as const

// Portalled; reka's layer stack makes Escape close the top-most dialog or sheet only.
// A bottom sheet on phones, centered from 640px (prototype Dialog).
// `bare`: the title and description are for screen readers only (a success screen that draws its own heading).
withDefaults(defineProps<{ open?: boolean; title: string; description?: string; size?: keyof typeof SIZES; bare?: boolean }>(), { size: 'md' })
defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()

/**
 * Opening focuses the sheet itself, never its first field: a focused field opens the keyboard, which covers the
 * sheet's buttons on a phone. A screen reader still starts inside the sheet; the keyboard comes when a field is tapped.
 */
function focusSheet(event: Event) {
  event.preventDefault()
  ;(event.target as HTMLElement | null)?.focus({ preventScroll: true })
}
</script>

<template>
  <DialogRoot :open="open" @update:open="$emit('update:open', $event)">
    <DialogPortal>
      <DialogOverlay class="fade-in fixed inset-0 z-50 bg-black/70" />
      <DialogContent :class="cn('pop fixed inset-x-0 bottom-0 z-50 mx-auto grid max-h-[calc(100dvh-1rem)] w-full gap-4 overflow-y-auto overscroll-contain rounded-t-xl border bg-background p-6 shadow-lg sm:inset-auto sm:left-1/2 sm:top-1/2 sm:max-h-[calc(100dvh-2rem)] sm:-translate-x-1/2 sm:-translate-y-1/2 sm:rounded-xl', SIZES[size])" style="padding-bottom: calc(1.5rem + env(safe-area-inset-bottom, 0px))" @open-auto-focus="focusSheet">
        <div v-if="$slots.icon && !bare" class="flex items-center gap-3 pr-6">
          <slot name="icon" />
          <div class="min-w-0">
            <DialogTitle class="truncate text-lg font-semibold leading-tight">{{ title }}</DialogTitle>
            <DialogDescription :class="description ? 'text-sm text-muted-foreground tnum' : 'sr-only'">{{ description || title }}</DialogDescription>
          </div>
        </div>
        <div v-else :class="bare ? 'sr-only' : 'space-y-1.5 pr-6'">
          <DialogTitle class="text-lg font-semibold leading-none tracking-tight">{{ title }}</DialogTitle>
          <DialogDescription :class="description ? 'text-sm text-muted-foreground' : 'sr-only'">{{ description || title }}</DialogDescription>
        </div>
        <slot />
        <div v-if="$slots.footer" class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"><slot name="footer" /></div>
        <DialogClose class="absolute right-4 top-4 rounded-sm opacity-70 transition-opacity hover:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-label="t('common.close')"><Icon name="X" :size="16" /></DialogClose>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
