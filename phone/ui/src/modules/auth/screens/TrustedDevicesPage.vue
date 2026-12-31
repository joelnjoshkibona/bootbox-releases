<script setup lang="ts">
import { orgPath } from '@/app/lib/nav'
import { backend } from '@/app/backend'
import { ask } from '@/app/lib/confirm'
import { useAuthStore } from '@/app/stores/auth'
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import Header from '@/components/ui/Header.vue'
import ListState from '@/components/ui/ListState.vue'
import Pill from '@/components/ui/Pill.vue'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { deviceRows, othersOf, usedWhen, type DeviceRow } from '../pages/account'
import { NotSavedYet } from '@/app/lib/held'

/**
 * Profile › Trusted devices (prototype TrustedDevices): the phones and browsers that skip the sign-in code for 30 days,
 * each with its name, when it was last used and its address. This phone is marked: it knows its own row from when it
 * was remembered at sign-in. Forget one (its next sign-in asks for the code; it is not signed out); Forget all others
 * keeps this phone. Each asks first. GET and DELETE /profile/trusted-devices.
 */
const { t } = useI18n()
const auth = useAuthStore()

const rows = ref<DeviceRow[]>([])
const loading = ref(true)
const failed = ref(false)
const busy = ref(false)

async function load() {
  loading.value = true
  failed.value = false
  try {
    rows.value = deviceRows(await backend().account!.trustedDevices(), auth.deviceId())
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
onMounted(load)

const others = computed(() => othersOf(rows.value))
const hasMine = computed(() => rows.value.some((d) => d.mine))
const nameOf = (d: DeviceRow) => d.device_name || t('account.devices.unnamed')

async function forget(d: DeviceRow) {
  const yes = await ask({ title: d.mine ? t('account.devices.forgetThisTitle') : t('account.devices.forgetTitle', { name: nameOf(d) }), text: t('account.devices.forgetText'), action: t('account.devices.forget'), tone: 'destructive', cancel: t('account.devices.keepIt') })
  if (!yes) return
  await run(async () => {
    await backend().account!.forgetDevice(d.id)
    if (d.mine) auth.forgetThisDevice()
    toast(t('account.devices.forgotten'), '', 'ShieldOff')
  })
}

async function forgetOthers() {
  const n = others.value.length
  const yes = await ask({ title: t('account.devices.forgetOthersTitle', { n }, n), text: hasMine.value ? t('account.devices.forgetOthersText') : t('account.devices.forgetAllText'), action: t('account.devices.forgetThem'), tone: 'destructive', cancel: t('account.devices.keepThem') })
  if (!yes) return
  await run(async () => {
    // the server forgets one device or all of them: with this phone among them, each other one goes by itself
    if (hasMine.value) for (const id of others.value) await backend().account!.forgetDevice(id)
    else await backend().account!.forgetDevice()
    toast(t('account.devices.othersForgotten'), '', 'ShieldOff')
  })
}

async function run(work: () => Promise<void>) {
  if (busy.value) return
  busy.value = true
  try {
    await work()
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('account.devices.failed'), '', 'CircleAlert')
  } finally {
    busy.value = false
    await load()
  }
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('account.devices.title')" pushed hide-search :parent="orgPath('/profile')" />
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-3 p-3 pb-8" data-testid="devices">
        <p class="px-1 text-sm text-muted-foreground">{{ t('account.devices.intro') }}</p>
        <ListState :loading="loading" :failed="failed" :empty="!rows.length" empty-icon="ShieldCheck" :empty-title="t('account.devices.none')" :empty-text="t('account.devices.noneText')" :skeletons="3" @retry="load">
          <div class="divide-y overflow-hidden rounded-xl border bg-card">
            <div v-for="d in rows" :key="d.id" class="flex items-center gap-3 px-4 py-3" :data-device="d.id" :data-mine="d.mine ? '1' : undefined">
              <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-muted"><Icon :name="/android|iphone|phone/i.test(d.device_name ?? '') ? 'Smartphone' : 'Monitor'" :size="18" class="text-muted-foreground" /></span>
              <span class="min-w-0 flex-1">
                <span class="flex items-center gap-2"><span class="min-w-0 break-words text-sm font-medium">{{ nameOf(d) }}</span><Pill v-if="d.mine" tone="primary">{{ t('account.devices.thisPhone') }}</Pill></span>
                <span class="block break-words text-xs text-muted-foreground">{{ d.mine ? t('account.devices.inUse') : t('account.devices.lastUsed', { when: usedWhen(d.last_used_at, t) }) }}</span>
                <span v-if="d.ip" class="block font-mono text-[11px] text-muted-foreground">{{ d.ip }}</span>
              </span>
              <Btn v="ghost" size="md" class="text-destructive" :disabled="busy" @click="forget(d)">{{ t('account.devices.forget') }}</Btn>
            </div>
          </div>
          <Btn v-if="others.length > (hasMine ? 0 : 1)" v="destructive-outline" full class="mt-3" :disabled="busy" data-testid="forget-others" @click="forgetOthers"><Icon name="LogOut" :size="16" />{{ t('account.devices.forgetOthers') }}</Btn>
        </ListState>
      </div>
    </div>
  </div>
</template>
