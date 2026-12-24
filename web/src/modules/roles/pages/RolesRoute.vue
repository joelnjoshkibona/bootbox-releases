<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import RolesPage from '@/modules/roles/pages/RolesPage.vue'
</script>

<template>
  <AccessGate><RolesPage /></AccessGate>
</template>
