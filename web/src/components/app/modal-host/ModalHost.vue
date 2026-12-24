<script setup lang="ts">
import { closeModal, modalStack } from '@/app/composables/useModal'

// Mounted once in App.vue. Renders the modal stack in opening order; each entry owns `open`, and a dialog
// asking to close (`update:open` false: Escape, overlay, X, its own Cancel) removes it from the stack.
</script>

<template>
  <component :is="m.component" v-for="m in modalStack" :key="m.id" v-bind="m.props" :open="m.open" @update:open="(v: boolean) => !v && closeModal(m.id)" />
</template>
