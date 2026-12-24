<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ReportRunPage from '@/modules/reports/pages/ReportRunPage.vue'
</script>

<template>
  <AccessGate segment="reports"><ReportRunPage /></AccessGate>
</template>
