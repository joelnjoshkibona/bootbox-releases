<script setup lang="ts">
/** The sign-in screen's picture side, the product's own. */
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <div class="flex h-full flex-col justify-end gap-3 p-10" data-testid="scenarios-brand">
    <Icon name="IdCard" :size="40" />
    <p class="text-2xl font-semibold tracking-tight">{{ t('scenarios.brand.title') }}</p>
    <p class="text-sm opacity-80">{{ t('scenarios.brand.sub') }}</p>
  </div>
</template>
