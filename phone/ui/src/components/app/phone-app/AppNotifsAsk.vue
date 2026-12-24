<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { enablePush, markPushAsked } from '@/app/lib/push'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * The kit's AppNotifsAsk (parts_appshell.js): explain first, then ask. After the first sign-in in the app one
 * card says what will arrive; Android's own question follows only Turn on. Not now ends the card for good and leaves
 * the switch in Notification settings (On this phone).
 */
defineProps<{ open?: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const busy = ref(false)

async function turnOn() {
  busy.value = true
  markPushAsked()
  try {
    const state = await enablePush()
    if (state === 'granted') toast(t('phoneApp.notifs.on'), t('phoneApp.notifs.onBody'), 'BellRing')
    else toast(t('phoneApp.notifs.refused'), t('phoneApp.notifs.refusedBody'), 'BellOff')
  } finally {
    busy.value = false
    emit('update:open', false)
  }
}
function notNow() {
  markPushAsked()
  emit('update:open', false)
}
const reasons = [
  { icon: 'CheckCheck', key: 'decided' },
  { icon: 'Inbox', key: 'waiting' },
  { icon: 'TriangleAlert', key: 'alert' },
]
</script>

<template>
  <AppDialog :open="open" :title="t('phoneApp.notifs.ask')" @update:open="(v: boolean) => (v ? emit('update:open', true) : notNow())">
    <div class="grid justify-items-center text-center">
      <span class="grid h-12 w-12 place-items-center rounded-full bg-primary/10 text-primary"><Icon name="BellRing" :size="22" /></span>
      <p class="mt-3 text-sm text-muted-foreground">{{ t('phoneApp.notifs.why', { product: t('shell.brand') }) }}</p>
      <ul class="mt-4 grid w-full gap-2 text-left text-sm">
        <li v-for="r in reasons" :key="r.key" class="flex items-start gap-2.5 rounded-lg border p-3"><Icon :name="r.icon" :size="16" class="mt-0.5 shrink-0 text-primary" />{{ t(`phoneApp.notifs.reasons.${r.key}`) }}</li>
      </ul>
      <p class="mt-3 text-xs text-muted-foreground">{{ t('phoneApp.notifs.quiet') }}</p>
      <div class="mt-5 grid w-full gap-2">
        <Button size="lg" :disabled="busy" @click="turnOn">{{ t('phoneApp.notifs.turnOn') }}</Button>
        <Button size="lg" variant="ghost" :disabled="busy" @click="notNow">{{ t('phoneApp.notifs.notNow') }}</Button>
      </div>
    </div>
  </AppDialog>
</template>
