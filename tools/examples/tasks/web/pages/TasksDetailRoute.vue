<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import TasksDetailPage from '@/modules/tasks/pages/TasksDetailPage.vue'
</script>

<template>
  <AccessGate><TasksDetailPage /></AccessGate>
</template>
