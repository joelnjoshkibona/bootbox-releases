<script setup lang="ts">
import { allowReports, reports } from '@/app/device/reports'
import { ask, confirmState } from '@/app/lib/confirm'
import { APP_NAME } from '@/app/lib/thisPhone'
import { lock } from '@/app/lock/lock'
import { onBeforeUnmount, watch } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * "Send error reports?": asked once, at the first error, in an app built to ask. It waits while the app is locked or
 * another question is open. Back counts as Don't send; Profile's switch changes the answer.
 */
const { t } = useI18n()
let timer: ReturnType<typeof setTimeout> | undefined
async function question() {
  if (!reports.asking) return
  if (lock.locked || confirmState.open) {
    timer = setTimeout(question, 3000)
    return
  }
  allowReports(await ask({ title: t('phone.reports.title'), text: t('phone.reports.text', { app: APP_NAME }), action: t('phone.reports.send'), cancel: t('phone.reports.dontSend') }))
}
watch(() => reports.asking, (now) => now && (timer = setTimeout(question, 1000)), { immediate: true })
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template><span hidden /></template>
