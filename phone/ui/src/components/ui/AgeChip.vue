<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import Pill from './Pill.vue'

/** How long the oldest open record has waited: this week, then days; amber past a week, red past thirty. */
defineProps<{ days: number | null }>()
const { t } = useI18n()
</script>

<template>
  <Pill v-if="days !== null && days > 0" round :tone="days > 30 ? 'destructive' : days > 7 ? 'warning' : 'muted'">{{ days > 7 ? t('phone.age.days', { n: days }) : t('phone.age.thisWeek') }}</Pill>
</template>
