<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ApprovalsPage from '@/modules/approvals/pages/ApprovalsPage.vue'
</script>

<template>
  <AccessGate><ApprovalsPage /></AccessGate>
</template>
