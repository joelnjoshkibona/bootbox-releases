<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import DelegationsPage from '@/modules/approvals/pages/DelegationsPage.vue'
</script>

<template>
  <AccessGate><DelegationsPage /></AccessGate>
</template>
