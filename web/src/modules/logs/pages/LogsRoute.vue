<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import LogsPage from '@/modules/logs/pages/LogsPage.vue'
</script>

<template>
  <AccessGate segment="logs"><LogsPage /></AccessGate>
</template>
