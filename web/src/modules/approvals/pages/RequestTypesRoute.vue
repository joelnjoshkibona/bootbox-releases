<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import RequestTypesPage from '@/modules/approvals/pages/RequestTypesPage.vue'
</script>

<template>
  <AccessGate><RequestTypesPage /></AccessGate>
</template>
