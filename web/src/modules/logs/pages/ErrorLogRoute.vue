<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ErrorLogPage from '@/modules/logs/pages/ErrorLogPage.vue'
</script>

<template>
  <AccessGate segment="logs"><ErrorLogPage /></AccessGate>
</template>
