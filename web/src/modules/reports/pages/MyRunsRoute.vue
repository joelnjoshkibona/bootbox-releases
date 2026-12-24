<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import MyRunsPage from '@/modules/reports/pages/MyRunsPage.vue'
</script>

<template>
  <AccessGate segment="reports"><MyRunsPage /></AccessGate>
</template>
