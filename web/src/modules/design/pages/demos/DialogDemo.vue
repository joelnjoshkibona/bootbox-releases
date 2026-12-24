<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { openModal } from '@/app/composables/useModal'
import DemoDetailSheet from '@/modules/design/pages/demos/DemoDetailSheet.vue'
import DemoPublishDialog from '@/modules/design/pages/demos/DemoPublishDialog.vue'

// Both open through the shared modal host (useModal), never a local ref(false).
</script>

<template>
  <div class="flex flex-wrap gap-2"><Button variant="outline" @click="openModal(DemoPublishDialog)">Open dialog</Button><Button variant="outline" @click="openModal(DemoDetailSheet)">Open sheet</Button></div>
</template>
