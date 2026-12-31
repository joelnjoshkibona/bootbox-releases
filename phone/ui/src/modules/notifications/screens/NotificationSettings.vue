<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import { notificationsApi, type MySettings } from '@/modules/notifications/api'
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMe } from '@/app/lib/session'
import { useRecord } from '@/app/lib/useRecord'
import Header from '@/components/ui/Header.vue'
import Toggle from '@/components/ui/Toggle.vue'
import { NotSavedYet } from '@/app/lib/held'

/*
 * Notification settings (the website's NotificationSettingsSheet): how requests and alerts reach ME. In-app is
 * always on (the bell and the Waiting badge); Email, SMS and Push can each be switched off. SMS needs a phone number on
 * the profile, Push needs the app on a phone. Every flip is saved at once, and put back if the server says no.
 */
const { t } = useI18n()
const { auth } = useMe()
const R = useRecord<MySettings>((signal) => notificationsApi.settings(signal))
onMounted(() => void R.load())
const s = computed(() => R.record.value)

const phone = computed(() => (s.value?.has_phone === false ? null : (auth.user?.phone ?? null)))
const rows = computed(() => [
  { key: 'email', icon: 'Mail', sub: auth.user?.email ?? '', off: false },
  { key: 'sms', icon: 'MessageSquare', sub: phone.value || t('approvals.settings.addPhone'), off: !phone.value },
  { key: 'push', icon: 'Smartphone', sub: s.value?.has_push ? t('approvals.settings.pushSub') : t('approvals.settings.pushInstall'), off: false },
] as const)

async function set(key: 'email' | 'sms' | 'push', on: boolean) {
  const before = s.value
  if (!before) return
  const next = { email: before.email, sms: before.sms, push: before.push, [key]: on }
  R.set({ ...before, ...next })
  try {
    const saved = await notificationsApi.saveSettings(next)
    if (saved && typeof saved.email === 'boolean') R.set({ ...before, ...saved })
  } catch (e) {
    R.set(before)
    if (!(e instanceof NotSavedYet)) toast(t('notifications.failed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('approvals.settings.title')" hide-search />
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-4 p-3 pb-8">
        <p class="px-1 text-sm text-muted-foreground">{{ t('approvals.settings.subtitle') }}</p>
        <div v-if="R.loading.value && !s" class="skel h-[200px] rounded-xl"></div>
        <div v-else-if="!s" class="flex items-center justify-between rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive" role="alert"><span>{{ t('phone.common.loadFailed') }}</span><button type="button" class="press h-8 px-2 font-semibold underline" @click="R.load()">{{ t('phone.common.retry') }}</button></div>
        <template v-else>
          <div class="divide-y overflow-hidden rounded-xl border bg-card">
            <div class="flex min-h-[48px] items-center gap-3.5 px-4 py-2.5">
              <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-muted"><Icon name="Bell" :size="18" class="text-muted-foreground" /></span>
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ t('notifications.channels.in_app') }}</span><span class="block break-words text-xs text-muted-foreground">{{ t('approvals.settings.inAppSub') }}</span></span>
              <span class="flex items-center gap-1 text-xs text-muted-foreground"><Icon name="Lock" :size="14" />{{ t('approvals.settings.alwaysOn') }}</span>
            </div>
            <div v-for="r in rows" :key="r.key" class="flex min-h-[48px] items-center gap-3.5 px-4 py-2.5">
              <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-muted"><Icon :name="r.icon" :size="18" class="text-muted-foreground" /></span>
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ t(`notifications.channels.${r.key}`) }}</span><span class="block break-words text-xs text-muted-foreground">{{ r.sub }}</span></span>
              <Toggle :model-value="s[r.key] && !r.off" :label="t(`notifications.channels.${r.key}`)" :locked="r.off" @update:model-value="set(r.key, $event)" />
            </div>
          </div>
          <p class="px-1 text-xs text-muted-foreground">{{ t('approvals.settings.footnote') }}</p>
        </template>
      </div>
    </div>
  </div>
</template>
