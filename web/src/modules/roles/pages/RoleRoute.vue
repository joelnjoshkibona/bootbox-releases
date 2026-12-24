<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import RolePage from '@/modules/roles/pages/RolePage.vue'
</script>

<template>
  <AccessGate><RolePage /></AccessGate>
</template>
