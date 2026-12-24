<script setup lang="ts">
/** The Users list drawn by the product instead (replacements.ts): the rest of Users stays the platform's. */
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <h1 class="text-xl font-semibold" data-testid="scenarios-staff-list">{{ t('scenarios.staffList') }}</h1>
</template>
