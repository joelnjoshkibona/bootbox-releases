<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import QueuePage from '@/modules/queue/pages/QueuePage.vue'
</script>

<template>
  <AccessGate segment="queue"><QueuePage /></AccessGate>
</template>
