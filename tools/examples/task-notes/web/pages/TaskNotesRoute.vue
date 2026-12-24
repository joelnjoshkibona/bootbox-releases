<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import TaskNotesPage from '@/modules/task-notes/pages/TaskNotesPage.vue'
</script>

<template>
  <AccessGate segment="task-notes"><TaskNotesPage /></AccessGate>
</template>
