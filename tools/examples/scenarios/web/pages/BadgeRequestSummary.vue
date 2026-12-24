<script setup lang="ts">
/** On an approval request about a user: the badge it is about. */
import { useI18n } from 'vue-i18n'

defineProps<{ request?: unknown; subject: { label: string; ref?: string } }>()
const { t } = useI18n()
</script>

<template>
  <p class="text-sm text-muted-foreground" data-testid="scenarios-request-badge">{{ t('scenarios.requestAbout', { name: subject.label }) }}</p>
</template>
