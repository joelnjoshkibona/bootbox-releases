<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

// One toast (prototype shell toasts): icon 16px, title 14px/500, one-line description 12px, popover card, max 384px.
// tone 'danger' is the respondent timer variant (destructive fill). `actions` are optional text buttons under the description.
withDefaults(defineProps<{ title: string; description?: string; icon?: string; tone?: 'default' | 'danger'; actions?: { label: string; onClick: () => void }[] }>(), { icon: 'CircleCheck', tone: 'default' })
defineEmits<{ closeToast: [] }>()
</script>

<template>
  <div :class="['pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-lg border p-3.5 shadow-lg', tone === 'danger' ? 'border-destructive/40 bg-destructive text-destructive-foreground' : 'bg-popover text-popover-foreground']">
    <Icon :name="icon" :class="['mt-0.5 shrink-0', tone === 'danger' ? '' : 'text-primary']" />
    <div class="min-w-0">
      <p class="text-sm font-medium">{{ title }}</p>
      <p v-if="description" :class="['text-xs', tone === 'danger' ? 'opacity-80' : 'text-muted-foreground']">{{ description }}</p>
      <div v-if="actions?.length" class="mt-1 flex flex-wrap gap-x-4">
        <button v-for="a in actions" :key="a.label" type="button" :class="['inline-flex items-center text-xs font-semibold underline-offset-2 hover:underline', tone === 'danger' ? '' : 'text-primary']" @click="a.onClick">{{ a.label }}</button>
      </div>
    </div>
  </div>
</template>
