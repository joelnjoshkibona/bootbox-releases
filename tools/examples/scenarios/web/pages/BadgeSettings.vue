<script setup lang="ts">
/** Settings › Badges: the line printed at the foot of every ID card (the API's settings group "scenarios"). */
import { Card } from '@/components/ui/card'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <Card class="grid gap-2 p-5" data-testid="scenarios-settings">
    <p class="font-medium">{{ t('scenarios.settingsTab') }}</p>
    <p class="text-sm text-muted-foreground">{{ t('scenarios.settingsHelp') }}</p>
  </Card>
</template>
