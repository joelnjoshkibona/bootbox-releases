<script setup lang="ts">
import { Avatar, AvatarStack } from '@/components/app/avatar'

const names = ['Amina Juma', 'Baraka Mushi', 'Rehema Said', 'Neema Kileo', 'Juma Hassan']
</script>

<template>
  <div class="grid gap-4">
    <div class="flex flex-wrap items-center gap-3">
      <Avatar name="Amina Juma" size="xs" /><Avatar name="Amina Juma" size="sm" /><Avatar name="Amina Juma" size="md" /><Avatar name="Amina Juma" size="lg" />
      <Avatar name="Baraka Mushi" tone="muted" /><Avatar v-for="p in names" :key="p" :name="p" tone="auto" />
    </div>
    <div class="flex flex-wrap items-center gap-6">
      <AvatarStack :names="names" />
      <AvatarStack :names="names.slice(0, 2)" show-count />
      <AvatarStack :names="names.slice(0, 3)" :total="12" size="sm" />
      <AvatarStack :names="[]" />
    </div>
  </div>
</template>
