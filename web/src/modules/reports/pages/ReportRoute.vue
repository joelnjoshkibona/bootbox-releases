<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ReportPage from '@/modules/reports/pages/ReportPage.vue'
</script>

<template>
  <AccessGate segment="reports"><ReportPage /></AccessGate>
</template>
