<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import LocationPage from '@/modules/locations/pages/LocationPage.vue'
</script>

<template>
  <AccessGate segment="locations"><LocationPage /></AccessGate>
</template>
