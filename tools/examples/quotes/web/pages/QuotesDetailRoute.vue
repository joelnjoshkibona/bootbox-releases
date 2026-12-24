<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import QuotesDetailPage from '@/modules/quotes/pages/QuotesDetailPage.vue'
</script>

<template>
  <AccessGate><QuotesDetailPage /></AccessGate>
</template>
