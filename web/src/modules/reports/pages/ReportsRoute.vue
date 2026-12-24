<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ReportsPage from '@/modules/reports/pages/ReportsPage.vue'
</script>

<template>
  <AccessGate segment="reports"><ReportsPage /></AccessGate>
</template>
