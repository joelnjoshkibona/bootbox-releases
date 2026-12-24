<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import RequestPage from '@/modules/approvals/pages/RequestPage.vue'
</script>

<template>
  <AccessGate><RequestPage /></AccessGate>
</template>
