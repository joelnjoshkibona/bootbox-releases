<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import TasksPage from '@/modules/tasks/pages/TasksPage.vue'
</script>

<template>
  <AccessGate segment="tasks"><TasksPage /></AccessGate>
</template>
