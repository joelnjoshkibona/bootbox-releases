<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'

/*
 * LockedField (prototype LockedField): the parent a form was opened for from a scoped tab ("New note" from a
 * task), shown with the label of the select it replaces, read-only and not focusable. The form sends the id.
 */
withDefaults(defineProps<{ label: string; value: string; sub?: string; icon?: string }>(), { sub: undefined, icon: 'Lock' })
const { t } = useI18n()
</script>

<template>
  <div class="grid gap-1.5" data-locked-field>
    <span class="text-sm font-medium">{{ label }}</span>
    <div class="flex min-h-9 items-center gap-2 rounded-md border bg-muted/40 px-3 py-1.5 text-sm" role="group" :aria-label="`${label}: ${value}`">
      <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ value }}</span><span v-if="sub" class="block truncate text-[11px] text-muted-foreground">{{ sub }}</span></span>
      <Icon :name="icon" :size="13" class="shrink-0 text-muted-foreground" /><span class="sr-only">{{ t('lockedField.hint') }}</span>
    </div>
  </div>
</template>
