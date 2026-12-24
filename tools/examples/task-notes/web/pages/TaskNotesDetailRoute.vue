<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import TaskNotesDetailPage from '@/modules/task-notes/pages/TaskNotesDetailPage.vue'
</script>

<template>
  <AccessGate><TaskNotesDetailPage /></AccessGate>
</template>
