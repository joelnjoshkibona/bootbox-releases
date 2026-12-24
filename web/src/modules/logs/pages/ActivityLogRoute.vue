<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ActivityLogPage from '@/modules/logs/pages/ActivityLogPage.vue'
</script>

<template>
  <AccessGate segment="logs"><ActivityLogPage /></AccessGate>
</template>
