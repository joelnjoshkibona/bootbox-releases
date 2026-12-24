<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Toaster as Sonner } from 'vue-sonner'
import 'vue-sonner/style.css'
import { TOAST_DURATION } from '@/components/app/toast/toast'

// Mount once in App.vue. Toasts sit bottom-center on phones and bottom-right from lg (prototype shell toasts).
const { t } = useI18n()
const wide = ref(false)
let mq: MediaQueryList | null = null
const onChange = () => (wide.value = !!mq?.matches)

onMounted(() => {
  if (typeof window === 'undefined' || !window.matchMedia) return
  mq = window.matchMedia('(min-width: 1024px)')
  onChange()
  mq.addEventListener?.('change', onChange)
})
onBeforeUnmount(() => mq?.removeEventListener?.('change', onChange))
</script>

<template>
  <Sonner :position="wide ? 'bottom-right' : 'bottom-center'" :duration="TOAST_DURATION" :gap="8" :offset="16" :mobile-offset="{ bottom: 16, left: 12, right: 12 }" :container-aria-label="t('toast.region')" :toast-options="{ unstyled: true }" :style="{ '--width': '384px' }" />
</template>
