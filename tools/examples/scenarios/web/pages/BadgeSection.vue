<script setup lang="ts">
/** A section of a user's Overview: their badge. */
import { Card } from '@/components/ui/card'
import { useI18n } from 'vue-i18n'

defineProps<{ record: Record<string, unknown>; recordId?: string }>()
const { t } = useI18n()
</script>

<template>
  <Card class="grid gap-1 p-5" data-testid="scenarios-badge-section">
    <p class="text-sm text-muted-foreground">{{ t('scenarios.badge') }}</p>
    <p class="font-medium">{{ record.badge_number ?? t('scenarios.noBadge') }}</p>
  </Card>
</template>
