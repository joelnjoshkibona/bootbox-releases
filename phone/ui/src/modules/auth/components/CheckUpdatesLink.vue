<script setup lang="ts">
import { APP_VERSION, IS_APP } from '@/app/lib/native'
import { checkAppVersion, updateAvailable, updateCheck, updater } from '@/app/lib/appUpdate'
import { appBundle, checkBundle } from '@/app/lib/appBundle'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * Check for updates at the foot of the sign-in screens (updating never needs a sign-in). One small line: the version,
 * and a tap asks the update source now. What it finds shows in the card at the top (LoginUpdate); this line says
 * Checking…, up to date, no connection, or the download. With a bundle update running it says which ("· update 2").
 */
const { t } = useI18n()
const checking = ref(false)
const asked = ref(false)

async function check() {
  if (checking.value) return
  checking.value = true
  asked.value = true
  try {
    await checkAppVersion()
    await checkBundle()
  } finally {
    checking.value = false
  }
}

const status = computed(() => {
  if (checking.value) return t('auth.login.updates.checking')
  if (updater.phase === 'downloading') return t('auth.login.updates.downloading', { n: updater.percent })
  if (appBundle.phase === 'downloading') return t('auth.login.updates.downloading', { n: appBundle.percent })
  if (!asked.value || updateAvailable.value || appBundle.phase === 'ready' || appBundle.phase === 'available') return ''
  if (updateCheck.result === 'offline' || updateCheck.result === 'error') return t('auth.login.updates.offline')
  return t('auth.login.updates.upToDate')
})
</script>

<template>
  <div v-if="IS_APP" class="mt-auto pb-3 pt-6 text-center text-xs text-muted-foreground" data-testid="login-check-updates">
    <button type="button" class="font-medium text-primary disabled:opacity-60" :disabled="checking" @click="check">{{ t('auth.login.updates.check') }}</button>
    <span> · {{ APP_VERSION }}</span>
    <span v-if="appBundle.installed > 0" data-testid="login-bundle-number"> · {{ t('phoneApp.bundle.label', { n: appBundle.installed }) }}</span>
    <span v-if="status" class="block pt-1" role="status">{{ status }}</span>
  </div>
</template>
