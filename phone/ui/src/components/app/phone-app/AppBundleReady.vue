<script setup lang="ts">
import Btn from '@/components/ui/Btn.vue'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { appBundle, bundleLater } from '@/app/lib/appBundle'
import { go } from '@/app/lib/nav'
import { useI18n } from 'vue-i18n'
import { APP_VERSION } from '@/app/lib/native'

/**
 * a bundle update (a new copy of the app's own files) is out, or downloaded and waiting (appBundle.ts). One notice,
 * once per launch: See the update opens the Updates page, the one place where it is downloaded and restarted into (as an
 * APK update is downloaded and installed there); Later leaves it there (the profile dot and Profile > Updates say so).
 * Nothing downloads from the notice. A withdrawn bundle (rollback) is offered the same way.
 */
defineProps<{ open?: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const offer = appBundle.offer
const rollback = appBundle.rollback
const notes = (offer?.notes ?? []).slice(0, 6)
const available = appBundle.phase === 'available'

function later() {
  bundleLater()
  emit('update:open', false)
}
function see() {
  bundleLater() // the notice does not come back this launch: the page and the dot carry it
  emit('update:open', false)
  go('/update')
}
</script>

<template>
  <AppDialog :open="open" :title="rollback ? t('phoneApp.bundle.rollbackTitle') : available ? t('phoneApp.bundle.availableN', { n: offer?.number ?? 0 }) : t('phoneApp.updateReadyV', { v: APP_VERSION, product: t('shell.brand') })" :description="available ? t('phoneApp.bundle.availableBody') : t('phoneApp.bundle.body')" @update:open="(v: boolean) => (v ? emit('update:open', true) : later())">
    <ul v-if="notes.length" class="grid gap-2 text-sm">
      <li v-for="n in notes" :key="n" class="flex items-start gap-2.5 rounded-lg border p-3"><Icon name="Sparkles" :size="15" class="mt-0.5 shrink-0 text-primary" />{{ n }}</li>
    </ul>
    <div class="mt-4 grid grid-cols-2 gap-3">
      <Btn v="outline" data-testid="bundle-later" @click="later">{{ t('phoneApp.later') }}</Btn>
      <Btn data-testid="bundle-see" @click="see"><Icon name="ArrowRight" :size="16" />{{ t('phoneApp.bundle.see') }}</Btn>
    </div>
  </AppDialog>
</template>
