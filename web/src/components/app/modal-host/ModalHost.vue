<script setup lang="ts">
import { closeModal, modalStack } from '@/app/composables/useModal'
import { ModalScope } from '@/app/composables/modalScope'

// Mounted once in App.vue. Renders the modal stack in opening order; each entry owns `open`, and a dialog
// asking to close (`update:open` false: Escape, overlay, X, its own Cancel) removes it from the stack.
// Each entry is drawn in its ModalScope, so what it holds knows which dialog it is in.
</script>

<template>
  <ModalScope v-for="m in modalStack" :id="m.id" :key="m.id"><component :is="m.component" v-bind="m.props" :open="m.open" @update:open="(v: boolean) => !v && closeModal(m.id)" /></ModalScope>
</template>
