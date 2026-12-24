<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import ActivityPage from '@/modules/activity/pages/ActivityPage.vue'
</script>

<template>
  <AccessGate segment="activity"><ActivityPage /></AccessGate>
</template>
