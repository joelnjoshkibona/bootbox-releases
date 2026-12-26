<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
/** A field the form was opened with, fixed: its value and a lock, never a control (the kit's LockedField). */
defineProps<{ label: string; value: string }>()
const { t } = useI18n()
</script>

<template>
  <div class="flex items-center gap-3 rounded-xl border bg-muted/50 p-3" :aria-label="`${label}: ${value}, ${t('phone.forms.fixed')}`" data-locked-field>
    <span class="min-w-0 flex-1 break-words text-sm font-medium">{{ value }}</span>
    <span class="flex shrink-0 items-center gap-1 text-xs text-muted-foreground"><Icon name="Lock" :size="13" />{{ t('phone.forms.fixed') }}</span>
  </div>
</template>
