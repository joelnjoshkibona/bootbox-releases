<script setup lang="ts">
/** The Users screen drawn by the product instead (replacements.ts): the rest of Users stays the platform's. */
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <h1 class="p-4 text-lg font-semibold" data-testid="scenarios-staff">{{ t('scenarios.staffList') }}</h1>
</template>
