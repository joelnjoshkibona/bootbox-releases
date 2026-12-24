<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ScheduledRunPage from '@/modules/scheduled-tasks/pages/ScheduledRunPage.vue'
</script>

<template>
  <AccessGate segment="scheduled-tasks"><ScheduledRunPage /></AccessGate>
</template>
