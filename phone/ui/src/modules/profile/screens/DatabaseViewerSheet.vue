<script setup lang="ts">
import { ApiError } from '@/app/lib/api'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { local } from '@/app/data/local'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Sheet from '@/components/ui/Sheet.vue'

/**
 * DEBUG BUILDS ONLY: starts the read-only database viewer and shows how to open it on a computer: the code to type,
 * the phone's Wi-Fi address, or adb forward. Profile shows the row only in a debug build; a release has no route for it.
 */
const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()
const { t } = useI18n()
const viewer = ref<{ running: boolean; code: string; port: number; addresses: string[]; adb: string; database: string } | null>(null)
const failure = ref('')

watch(() => props.open, async (o) => {
  if (!o) return
  failure.value = ''
  try {
    viewer.value = await local('/debug/database-viewer/start', { method: 'POST' })
  } catch (e) {
    failure.value = e instanceof ApiError ? e.message : t('phone.common.loadFailed')
  }
})
async function stop() {
  await local('/debug/database-viewer/stop', { method: 'POST' }).catch(() => undefined)
  viewer.value = null
  emit('close')
}
</script>

<template>
  <Sheet :open="open" :title="t('phone.debug.title')" :sub="t('phone.debug.sub')" @close="emit('close')">
    <div class="space-y-3 px-4 pb-4 text-sm" data-testid="database-viewer">
      <ErrorLine :show="!!failure">{{ failure }}</ErrorLine>
      <template v-if="viewer">
        <p class="text-xs text-muted-foreground">{{ t('phone.debug.code') }}</p>
        <p class="text-3xl font-bold tracking-[0.3em] tnum">{{ viewer.code }}</p>
        <p v-if="!viewer.running" class="text-xs text-warning">{{ t('phone.debug.notRunning') }}</p>
        <div>
          <p class="text-xs text-muted-foreground">{{ t('phone.debug.usb') }}</p>
          <p class="font-mono text-xs">{{ viewer.adb }} → http://localhost:{{ viewer.port }}</p>
        </div>
        <div v-if="viewer.addresses.length">
          <p class="text-xs text-muted-foreground">{{ t('phone.debug.wifi') }}</p>
          <p v-for="a in viewer.addresses" :key="a" class="font-mono text-xs">http://{{ a }}:{{ viewer.port }}</p>
        </div>
        <p class="text-xs text-muted-foreground">{{ t('phone.debug.readOnly') }}</p>
      </template>
    </div>
    <template #footer><Btn full v="outline" @click="stop">{{ t('phone.debug.stop') }}</Btn></template>
  </Sheet>
</template>
