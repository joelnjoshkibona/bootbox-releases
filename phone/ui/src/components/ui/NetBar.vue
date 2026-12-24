<script setup lang="ts">
import { useTopStrip } from '@/app/lib/chrome'
import { Icon } from '@/components/ui/icon'
import { check, connection } from '@/app/lib/connection'
import { useI18n } from 'vue-i18n'
import { DATA_MODE } from '@/app/data'

/**
 * No signal (phone kit NetBar): a strip under the status bar while the API cannot be reached; the page keeps what it
 * has. In sync mode the work goes on and the changes wait; on the phone nothing needs a signal, so there is no strip.
 */
const { t } = useI18n()
const stripTop = useTopStrip(0, () => connection.lost && DATA_MODE !== 'phone')
</script>

<template>
  <div v-if="connection.lost && DATA_MODE !== 'phone'" class="relative z-20 flex shrink-0 items-center gap-2 bg-warning/15 px-3 py-2 text-sm text-warning" :style="{ paddingTop: stripTop }" role="status">
    <Icon name="WifiOff" :size="16" class="shrink-0" />
    <!-- the whole message, on two lines if it needs them (cut, it lost its point) -->
    <span class="line-clamp-2 min-w-0 flex-1 font-medium">{{ DATA_MODE === 'sync' ? t('phone.sync.noSignal') : t('phone.net.lost') }}</span>
    <button type="button" class="press shrink-0 rounded-md px-2 py-1 text-xs font-semibold underline" :disabled="connection.checking" @click="check()">{{ t('phone.net.retry') }}</button>
  </div>
</template>
