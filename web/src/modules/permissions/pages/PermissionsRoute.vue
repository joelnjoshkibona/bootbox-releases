<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import PermissionsPage from '@/modules/permissions/pages/PermissionsPage.vue'
</script>

<template>
  <AccessGate segment="permissions"><PermissionsPage /></AccessGate>
</template>
