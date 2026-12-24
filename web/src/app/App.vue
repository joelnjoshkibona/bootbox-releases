<script setup lang="ts">
import { ModalHost } from '@/components/app/modal-host'
import { PageCurtain } from '@/components/app/curtain'
import { Toaster } from '@/components/app/toast'
import { useTheme } from '@/app/composables/useTheme'

useTheme()
</script>

<template>
  <RouterView />
  <ModalHost />
  <Toaster />
  <PageCurtain />
</template>
