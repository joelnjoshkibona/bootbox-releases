<script setup lang="ts">
import { ModalHost } from '@/components/app/modal-host'
import { Toaster } from '@/components/app/toast'
import { AppBackHint, AppUpdateRequired } from '@/components/app/phone-app'
import { useTheme } from '@/app/composables/useTheme'
import { RouterView } from 'vue-router'
import Confirm from '@/components/ui/Confirm.vue'
import DoneMoment from '@/app/motion/DoneMoment.vue'
import SplashOpen from '@/app/motion/SplashOpen.vue'
import { ref, watch } from 'vue'
import { router } from '@/app/router'

useTheme()
// the splash opens onto the first page as soon as the router has it
const ready = ref(false)
void router.isReady().then(() => (ready.value = true), () => (ready.value = true))
// the native splash plays its exit once the app is ready, not when its page has loaded (wait_for_app)
watch(ready, (r) => r && ((window as unknown as { __appReady?: boolean }).__appReady = true))
</script>

<template>
  <div class="relative flex h-full flex-col overflow-hidden bg-background text-foreground">
    <RouterView />
    <Confirm />
    <ModalHost />
    <Toaster />
    <AppBackHint />
    <AppUpdateRequired />
    <DoneMoment />
    <SplashOpen :ready="ready" />
  </div>
</template>
