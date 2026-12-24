<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ActivityEntryPage from '@/modules/activity/pages/ActivityEntryPage.vue'
</script>

<template>
  <AccessGate segment="activity"><ActivityEntryPage /></AccessGate>
</template>
