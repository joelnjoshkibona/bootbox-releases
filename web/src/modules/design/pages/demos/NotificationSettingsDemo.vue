<script setup lang="ts">
import NotificationSettingsSheet from '@/components/app/approvals/NotificationSettingsSheet.vue'
import { Button } from '@/components/ui/button'
import { openModal } from '@/app/composables/useModal'
</script>

<template>
  <div class="flex flex-wrap gap-2">
    <Button variant="outline" @click="openModal(NotificationSettingsSheet, { email: 'amina.juma@kilimaretail.example', phone: '+255 700 046 102', hasPush: true })">With phone and push</Button>
    <Button variant="outline" @click="openModal(NotificationSettingsSheet, { email: 'rehema.mrema@kilimaretail.example', phone: null })">Without</Button>
  </div>
</template>
