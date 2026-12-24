<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { Switch } from '@/components/ui/switch'
import { reactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { CHANNELS, type Channel } from '@/components/app/approvals/types'

/*
 * The signed-in user's own channel switches (prototype NotifPrefsSheet, and the Notifications My settings tab): how
 * notifications reach me. In-app is always on (locked); Email, SMS and Push can be switched off. SMS needs a phone
 * number, Push needs the app on a device. `prefs` seeds the switches; every flip is emitted as `change`, which the
 * caller saves; without `prefs` all three start on.
 */
const props = withDefaults(defineProps<{ email?: string | null; phone?: string | null; hasPush?: boolean; prefs?: { email: boolean; sms: boolean; push: boolean } | null }>(), { hasPush: false, prefs: null })
const emit = defineEmits<{ change: [channel: Channel, on: boolean] }>()
const { t } = useI18n()

const on = reactive<Record<string, boolean>>({ email: true, sms: true, push: true })
watch(
  () => props.prefs,
  (v) => v && Object.assign(on, { email: v.email, sms: v.sms, push: v.push }),
  { immediate: true, deep: true },
)
function set(key: Channel, value: boolean) {
  on[key] = value
  emit('change', key, value)
}
const sub = (key: Channel) => {
  if (key === 'in_app') return t('approvals.settings.inAppSub')
  if (key === 'email') return props.email ?? ''
  if (key === 'sms') return props.phone || t('approvals.settings.addPhone')
  return props.hasPush ? t('approvals.settings.pushSub') : t('approvals.settings.pushInstall')
}
const disabled = (key: Channel) => key === 'sms' && !props.phone
</script>

<template>
  <div class="grid content-start gap-3">
    <div v-for="c in CHANNELS" :key="c.key" :class="['flex items-center gap-3 rounded-lg border p-3', c.key !== 'in_app' && !disabled(c.key) && 'cursor-pointer']" @click="c.key !== 'in_app' && !disabled(c.key) && set(c.key, !on[c.key])">
      <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon :name="c.icon" :size="16" /></span>
      <div class="min-w-0 flex-1"><p class="text-sm font-medium">{{ t(`approvals.channels.${c.key}`) }}</p><p class="truncate text-xs text-muted-foreground">{{ sub(c.key) }}</p></div>
      <Switch v-if="c.key !== 'in_app'" :model-value="on[c.key] && !disabled(c.key)" :disabled="disabled(c.key)" :aria-label="t(`approvals.channels.${c.key}`)" @click.stop @update:model-value="set(c.key, $event)" />
      <Icon v-else name="Lock" :size="14" class="text-muted-foreground" :aria-label="t('approvals.settings.alwaysOn')" />
    </div>
    <p class="text-xs text-muted-foreground">{{ t('approvals.settings.footnote') }}</p>
  </div>
</template>
