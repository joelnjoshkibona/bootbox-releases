<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'

// One toast (prototype shell toasts): icon 16px, title 14px/500, one-line description 12px, popover card, max 384px.
// tone 'danger' is the respondent timer variant (destructive fill). `actions` are optional text buttons under the description.
// `undo` adds an Undo button and a bar that drains over `undoFor` ms.
withDefaults(defineProps<{ title: string; description?: string; icon?: string; tone?: 'default' | 'danger'; actions?: { label: string; onClick: () => void }[]; undo?: () => void; undoFor?: number }>(), { icon: 'CircleCheck', tone: 'default' })
const { t } = useI18n()
defineEmits<{ closeToast: [] }>()
</script>

<template>
  <div :class="['pointer-events-auto relative flex w-full max-w-sm items-start gap-3 overflow-hidden rounded-lg border p-3.5 shadow-lg', tone === 'danger' ? 'border-destructive/40 bg-destructive text-destructive-foreground' : 'bg-popover text-popover-foreground']">
    <Icon :name="icon" :class="['mt-0.5 shrink-0', tone === 'danger' ? '' : 'text-primary']" />
    <div class="min-w-0 flex-1">
      <p class="text-sm font-medium">{{ title }}</p>
      <p v-if="description" :class="['text-xs', tone === 'danger' ? 'opacity-80' : 'text-muted-foreground']">{{ description }}</p>
      <div v-if="actions?.length" class="mt-1 flex flex-wrap gap-x-4">
        <button v-for="a in actions" :key="a.label" type="button" :class="['inline-flex items-center text-xs font-semibold underline-offset-2 hover:underline', tone === 'danger' ? '' : 'text-primary']" @click="a.onClick">{{ a.label }}</button>
      </div>
    </div>
    <button v-if="undo" type="button" class="press -my-1 shrink-0 rounded-md px-2 py-1 text-sm font-semibold text-primary" data-testid="toast-undo" @click="undo">{{ t('phone.common.undo') }}</button>
    <span v-if="undo" class="toast-undo-bar absolute inset-x-0 bottom-0 h-0.5 origin-left bg-primary/60" :style="{ animationDuration: `${undoFor ?? 5000}ms` }" aria-hidden="true"></span>
  </div>
</template>

<style scoped>
.toast-undo-bar { animation: toast-undo-drain linear forwards; }
@keyframes toast-undo-drain { from { transform: scaleX(1); } to { transform: scaleX(0); } }
@media (prefers-reduced-motion: reduce) { .toast-undo-bar { animation: none; } }
</style>
