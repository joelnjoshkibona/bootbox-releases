<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import RequestLogPage from '@/modules/logs/pages/RequestLogPage.vue'
</script>

<template>
  <AccessGate segment="logs"><RequestLogPage /></AccessGate>
</template>
