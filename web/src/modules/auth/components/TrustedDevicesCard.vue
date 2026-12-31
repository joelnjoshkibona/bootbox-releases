<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { accountSecurityApi, type TrustedDevice } from '@/app/lib/accountSecurityApi'
import { formatStamp } from '@/app/lib/queue'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { NotSavedYet } from '@/app/lib/held'

/*
 * Trusted devices on Profile: the browsers and phones the user chose to remember at sign-in, which skip the second step
 * for 30 days. Forgetting one makes its next sign-in ask for the code again; it does not sign it out.
 */
const { t, locale } = useI18n()
const devices = ref<TrustedDevice[] | null>(null)
const failed = ref(false)
const busy = ref(false)

async function load() {
  failed.value = false
  try {
    devices.value = await accountSecurityApi.trustedDevices()
  } catch {
    failed.value = true
  }
}

async function forget(id?: number) {
  busy.value = true
  try {
    await (id === undefined ? accountSecurityApi.forgetAllDevices() : accountSecurityApi.forgetDevice(id))
    toast(id === undefined ? t('auth.devices.allForgotten') : t('auth.devices.forgotten'), '', 'ShieldOff')
    await load()
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('auth.profile.failed'), '', 'CircleAlert')
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <Card id="devices" class="grid gap-3 p-4 sm:p-5" data-testid="trusted-devices">
    <div>
      <h3 class="font-semibold">{{ t('auth.devices.title') }}</h3>
      <p class="text-xs text-muted-foreground">{{ t('auth.devices.hint') }}</p>
    </div>
    <p v-if="failed" class="text-sm text-destructive">{{ t('auth.devices.loadFailed') }} <button type="button" class="font-medium underline" @click="load">{{ t('auth.devices.retry') }}</button></p>
    <p v-else-if="devices === null" class="flex items-center gap-2 text-sm text-muted-foreground"><Icon name="LoaderCircle" :size="14" class="animate-spin" />{{ t('auth.devices.loading') }}</p>
    <p v-else-if="!devices.length" class="text-sm text-muted-foreground">{{ t('auth.devices.none') }}</p>
    <template v-else>
      <ul class="grid divide-y rounded-md border">
        <li v-for="d in devices" :key="d.id" class="flex flex-wrap items-center gap-3 p-3">
          <Icon name="MonitorSmartphone" :size="16" class="shrink-0 text-muted-foreground" />
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium">{{ d.device_name || t('auth.devices.unnamed') }}</p>
            <p class="text-xs text-muted-foreground">{{ t('auth.devices.lastUsed', { when: formatStamp(d.last_used_at, locale), ip: d.ip || '–' }) }}</p>
          </div>
          <Button type="button" variant="outline" size="sm" :disabled="busy" @click="forget(d.id)">{{ t('auth.devices.forget') }}</Button>
        </li>
      </ul>
      <div v-if="devices.length > 1"><Button type="button" variant="ghost" size="sm" class="text-destructive" :disabled="busy" @click="forget()">{{ t('auth.devices.forgetAll') }}</Button></div>
    </template>
  </Card>
</template>
