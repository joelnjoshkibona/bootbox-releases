<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import QueueRunPage from '@/modules/queue/pages/QueueRunPage.vue'
</script>

<template>
  <AccessGate segment="queue"><QueueRunPage /></AccessGate>
</template>
