<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import LocationsPage from '@/modules/locations/pages/LocationsPage.vue'
</script>

<template>
  <AccessGate segment="locations"><LocationsPage /></AccessGate>
</template>
