<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ProductsPage from '@/modules/products/pages/ProductsPage.vue'
</script>

<template>
  <AccessGate segment="products"><ProductsPage /></AccessGate>
</template>
