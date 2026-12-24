<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ProductsDetailPage from '@/modules/products/pages/ProductsDetailPage.vue'
</script>

<template>
  <AccessGate><ProductsDetailPage /></AccessGate>
</template>
