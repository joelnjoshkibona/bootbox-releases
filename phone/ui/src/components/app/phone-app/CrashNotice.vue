<script setup lang="ts">
import { useTopStrip } from '@/app/lib/chrome'
import { Icon } from '@/components/ui/icon'
import { exportLog, lastCrash } from '@/app/device/log'
import { reportError } from '@/app/device/reports'
import { APP_NAME } from '@/app/lib/thisPhone'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * "<App> closed unexpectedly · Export the log" (B4): on the next start after a crash, the native log says so once. The strip offers
 * to export and share the log, and goes away when dismissed.
 */
const { t } = useI18n()
const crashed = ref(false)
const stripTop = useTopStrip(1, () => crashed.value)
onMounted(async () => {
  const crash = await lastCrash()
  crashed.value = crash.crashed
  if (crash.crashed) void reportError('crash', `The app closed unexpectedly (${crash.what || 'no report'})`)
})
const share = async () => {
  await exportLog()
  crashed.value = false
}
</script>

<template>
  <div v-if="crashed" class="relative z-20 flex shrink-0 items-center gap-2 bg-destructive/10 px-3 py-2 text-sm text-destructive" :style="{ paddingTop: stripTop }" role="alert" data-testid="crash-notice">
    <Icon name="TriangleAlert" :size="16" class="shrink-0" />
    <span class="min-w-0 flex-1 break-words font-medium">{{ t('phone.log.crashed', { app: APP_NAME }) }}</span>
    <button type="button" class="press shrink-0 rounded-md px-2 py-1 text-xs font-semibold underline" @click="share">{{ t('phone.log.export') }}</button>
    <button type="button" class="press shrink-0 rounded-md px-2 py-1 text-xs font-medium" :aria-label="t('phone.common.close')" @click="crashed = false"><Icon name="X" :size="14" /></button>
  </div>
</template>
