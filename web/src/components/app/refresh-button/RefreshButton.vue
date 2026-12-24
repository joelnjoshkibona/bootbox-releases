<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tooltip } from '@/components/ui/tooltip'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { agoParts, useNow } from '@/components/app/refresh-button/ago'

/**
 * Refresh (prototype RefreshButton): ghost sm button, spinner while loading, tooltip "Updated 2 min ago".
 * Icon-only on phones unless `labeled` (some prototype pages draw a plain labeled Refresh). The page keeps its content,
 * dimmed, until new data arrives.
 */
const props = withDefaults(defineProps<{ loading?: boolean; updatedAt?: number; iconOnly?: boolean; labeled?: boolean }>(), { loading: false, iconOnly: false, labeled: false })
defineEmits<{ refresh: [] }>()

const { t } = useI18n()
const now = useNow()
const ago = computed(() => {
  if (!props.updatedAt) return t('refresh.ago.justNow')
  const p = agoParts(props.updatedAt, now.value)
  return p.key === 'justNow' ? t('refresh.ago.justNow') : t(`refresh.ago.${p.key}`, { n: p.n })
})
</script>

<template>
  <Tooltip :content="t('refresh.updated', { ago })" side="bottom">
    <Button variant="ghost" size="sm" :class="iconOnly ? 'gap-1.5 w-8 px-0' : labeled ? 'gap-1.5' : 'gap-1.5 max-sm:w-8 max-sm:px-0'" :disabled="loading" :aria-label="t('refresh.aria', { ago })" @click="$emit('refresh')">
      <Icon name="RefreshCw" :size="15" :class="loading && 'animate-spin'" /><span v-if="!iconOnly" :class="labeled ? '' : 'hidden sm:inline'">{{ t('refresh.label') }}</span>
    </Button>
  </Tooltip>
</template>
