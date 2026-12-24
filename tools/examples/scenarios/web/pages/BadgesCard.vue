<script setup lang="ts">
/** Home's card: users without a badge yet. */
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <Card class="flex items-center gap-3 p-5" data-testid="scenarios-home-card">
    <Icon name="IdCard" :size="20" />
    <p class="text-sm">{{ t('scenarios.homeCard') }}</p>
  </Card>
</template>
