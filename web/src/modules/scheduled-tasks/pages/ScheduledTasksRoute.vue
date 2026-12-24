<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ScheduledTasksPage from '@/modules/scheduled-tasks/pages/ScheduledTasksPage.vue'
</script>

<template>
  <AccessGate segment="scheduled-tasks"><ScheduledTasksPage /></AccessGate>
</template>
