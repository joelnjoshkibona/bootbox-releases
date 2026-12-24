<script setup lang="ts">
import { Sheet } from '@/components/ui/sheet'
import { useI18n } from 'vue-i18n'
import MyChannelSwitches from '@/components/app/approvals/MyChannelSwitches.vue'
import type { Channel } from '@/components/app/approvals/types'

/*
 * Personal notification settings in a sheet (prototype NotifPrefsSheet): the user's own channel switches. The
 * caller loads GET /my-notification-settings into `prefs` and saves every `change` (PUT).
 */
withDefaults(defineProps<{ open?: boolean; email?: string | null; phone?: string | null; hasPush?: boolean; prefs?: { email: boolean; sms: boolean; push: boolean } | null }>(), { open: false, hasPush: false, prefs: null })
const emit = defineEmits<{ 'update:open': [value: boolean]; change: [channel: Channel, on: boolean] }>()
const { t } = useI18n()
</script>

<template>
  <Sheet :open="open" :title="t('approvals.settings.title')" @update:open="emit('update:open', $event)">
    <div class="border-b p-4 pr-12">
      <h2 class="font-semibold">{{ t('approvals.settings.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('approvals.settings.subtitle') }}</p>
    </div>
    <div class="overflow-y-auto p-4">
      <MyChannelSwitches :email="email" :phone="phone" :has-push="hasPush" :prefs="prefs" @change="(c, v) => emit('change', c, v)" />
    </div>
  </Sheet>
</template>
