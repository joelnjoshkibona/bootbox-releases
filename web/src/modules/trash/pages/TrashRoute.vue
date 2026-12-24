<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import TrashPage from '@/modules/trash/pages/TrashPage.vue'
</script>

<template>
  <AccessGate segment="trash"><TrashPage /></AccessGate>
</template>
