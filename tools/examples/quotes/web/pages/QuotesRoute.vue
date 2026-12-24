<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import QuotesPage from '@/modules/quotes/pages/QuotesPage.vue'
</script>

<template>
  <AccessGate segment="quotes"><QuotesPage /></AccessGate>
</template>
