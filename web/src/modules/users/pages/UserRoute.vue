<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import UserPage from '@/modules/users/pages/UserPage.vue'
</script>

<template>
  <AccessGate><UserPage /></AccessGate>
</template>
