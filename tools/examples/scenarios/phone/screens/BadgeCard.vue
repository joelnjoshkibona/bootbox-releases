<script setup lang="ts">
/** Home's card: give every user a badge. */
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <div class="rounded-xl border bg-card p-4 text-sm" data-testid="scenarios-home-card">{{ t('scenarios.homeCard') }}</div>
</template>
