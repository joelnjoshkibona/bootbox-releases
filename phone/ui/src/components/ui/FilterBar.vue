<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'

/** The bar every list starts with (phone kit): Refresh, and one pill that says what is filtered and opens the filters. */
defineProps<{ summary: string; active?: boolean; loading?: boolean }>()
defineEmits<{ refresh: []; open: [] }>()
const { t } = useI18n()
</script>

<template>
  <div class="sticky top-0 z-10 flex items-center gap-2 border-b bg-background px-3 py-2.5">
    <button type="button" class="press grid h-9 w-9 shrink-0 place-items-center rounded-md border bg-muted/50" :aria-label="t('phone.common.refresh')" @click="$emit('refresh')"><Icon name="RefreshCw" :size="18" :class="loading ? 'animate-spin' : ''" /></button>
    <button type="button" class="press flex h-9 min-w-0 flex-1 items-center gap-2.5 rounded-md border bg-muted/50 px-3 text-left text-sm" @click="$emit('open')">
      <Icon name="SlidersHorizontal" :size="17" class="shrink-0 text-muted-foreground" />
      <span :class="['min-w-0 flex-1 break-words', active ? 'font-medium' : 'text-muted-foreground']">{{ summary }}</span>
      <span v-if="active" class="h-2 w-2 shrink-0 rounded-full bg-primary"></span>
    </button>
  </div>
</template>
