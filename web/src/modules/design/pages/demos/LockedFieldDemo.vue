<script setup lang="ts">
import { LockedField } from '@/components/app/locked-field'
</script>

<template>
  <div class="grid max-w-sm gap-4">
    <LockedField label="Location" value="Shop" sub="OS-01 · set by the page you came from" />
    <LockedField label="Customer" value="Peter Ngowi" />
  </div>
</template>
