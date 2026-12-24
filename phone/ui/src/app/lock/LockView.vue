<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { signOutOfThisPhone } from '@/app/lib/signOut'
import { cancelChangingPin, lock, savePin, unlockWithFingerprint, unlockWithPin } from '@/app/lock/lock'
import { useOrgStore } from '@/app/stores/org'
import Btn from '@/components/ui/Btn.vue'
import PinPad from '@/components/ui/PinPad.vue'
import { useLayerFocus } from '@/app/lib/useLayerFocus'

/*
 * The lock screen, over everything. Two jobs:
 *  - unlock: the fingerprint first (where the phone has one), the PIN pad always; wrong PINs count down and the fifth
 *    signs out;
 *  - set a PIN: required when the owner turned the lock on and there is none yet, or chosen (Profile › Change PIN, which
 *    asks the current one first). Typed twice.
 * Sign out is always here: it wipes the phone. The confirmation is inline, because it sits over the shell's own.
 */
const { t } = useI18n()
const router = useRouter()
const orgs = useOrgStore()

const show = computed(() => lock.locked || lock.setting || lock.changing)
const setting = computed(() => lock.setting || lock.changing)
const step = ref<'current' | 'new' | 'confirm'>('new')
const first = ref('')
const current = ref('')
const pad = ref<InstanceType<typeof PinPad> | null>(null)
const error = ref(false)
const message = ref('')
const busy = ref(false)
const askingOut = ref(false)
const product = computed(() => t('shell.brand'))
// a screen reader reads the lock, not the screen behind it
const layer = ref<HTMLElement | null>(null)
const { keepTab } = useLayerFocus(show, layer)

function begin() {
  first.value = ''
  current.value = ''
  message.value = ''
  error.value = false
  askingOut.value = false
  step.value = lock.changing ? 'current' : 'new'
  void nextTick(() => pad.value?.reset())
}
watch(show, (v) => {
  if (!v) return
  begin()
  if (!setting.value && lock.bio) void fingerprint()
})
watch(() => lock.changing, begin)

async function fingerprint() {
  await unlockWithFingerprint(t('phone.lock.bioTitle', { product: product.value }), orgs.current?.name ?? '', t('phone.lock.usePin'))
}

async function signOut(notice?: string) {
  busy.value = true
  try {
    await signOutOfThisPhone(router)
    toast(notice ?? t('shell.signedOut'), '', 'LogOut')
  } finally {
    busy.value = false
    askingOut.value = false
  }
}

function wrong(left: number) {
  error.value = true
  message.value = t('phone.lock.wrong', { n: left }, left)
  pad.value?.reset() // at once: the user may already be typing the next try
  setTimeout(() => (error.value = false), 350) // only the shake waits
}

async function complete(pin: string) {
  if (busy.value) return
  busy.value = true
  try {
    if (!setting.value) {
      const r = await unlockWithPin(pin)
      if (r === 'signout') return void (await signOut(t('phone.lock.signedOutWrong')))
      if (r === 'wrong') wrong(lock.triesLeft)
      return
    }
    if (step.value === 'current') {
      current.value = pin
      step.value = 'new'
      message.value = ''
    } else if (step.value === 'new') {
      first.value = pin
      step.value = 'confirm'
      message.value = ''
    } else if (pin !== first.value) {
      step.value = 'new'
      message.value = t('phone.lock.mismatch')
    } else {
      const r = await savePin(first.value, current.value || undefined)
      if (r === 'ok') return void toast(t('phone.lock.saved'), '', 'Lock')
      if (r === 'signout') return void (await signOut(t('phone.lock.signedOutWrong')))
      step.value = 'current'
      wrong(lock.triesLeft)
    }
    pad.value?.reset()
  } finally {
    busy.value = false
  }
}

const title = computed(() => (!setting.value ? t('phone.lock.title', { product: product.value }) : step.value === 'current' ? t('phone.lock.currentTitle') : step.value === 'confirm' ? t('phone.lock.confirmTitle') : t('phone.lock.newTitle')))
const sub = computed(() =>
  !setting.value ? t('phone.lock.sub', { org: orgs.current?.name ?? '', n: lock.minutes }, lock.minutes) : step.value === 'new' && !lock.changing ? t('phone.lock.newText', { product: product.value, n: lock.minutes }, lock.minutes) : t('phone.lock.stepText'),
)
</script>

<template>
  <div v-if="show" ref="layer" tabindex="-1" class="absolute inset-0 z-[110] flex flex-col bg-background px-6" :style="{ paddingTop: 'calc(24px + var(--sa-top))', paddingBottom: 'calc(20px + var(--sa-bottom))' }" role="dialog" aria-modal="true" :aria-label="title" data-testid="lock" @keydown.tab="keepTab">
    <div class="flex flex-1 flex-col items-center justify-center text-center">
      <span class="grid h-14 w-14 place-items-center rounded-2xl bg-primary/10 text-primary"><Icon name="Lock" :size="26" /></span>
      <h2 class="mt-4 text-xl font-semibold" data-testid="lock-title">{{ title }}</h2>
      <p class="mt-1 max-w-[280px] text-sm text-muted-foreground">{{ sub }}</p>
      <p :class="['mt-3 min-h-5 text-sm', error ? 'font-medium text-destructive' : 'text-muted-foreground']" role="status" data-testid="lock-message">{{ message }}</p>
      <div class="mt-3 w-full"><PinPad ref="pad" :disabled="busy" :error="error" @complete="complete" /></div>
      <Btn v-if="!setting && lock.bio" v="ghost" class="mt-4" @click="fingerprint"><Icon name="Fingerprint" :size="18" />{{ t('phone.lock.fingerprint') }}</Btn>
    </div>

    <div v-if="askingOut" class="rounded-xl border bg-card p-4 text-left">
      <p class="text-sm font-semibold">{{ t('phone.lock.signOutTitle') }}</p>
      <p class="mt-1 text-xs text-muted-foreground">{{ t('phone.lock.signOutText') }}</p>
      <div class="mt-3 grid grid-cols-2 gap-2"><Btn v="outline" :disabled="busy" @click="askingOut = false">{{ t('phone.profile.stay') }}</Btn><Btn v="destructive" :disabled="busy" data-testid="lock-sign-out-yes" @click="signOut()">{{ t('shell.userMenu.signOut') }}</Btn></div>
    </div>
    <div v-else class="flex items-center justify-between">
      <button v-if="lock.changing" type="button" class="press h-9 px-3 text-sm font-medium text-muted-foreground" @click="cancelChangingPin">{{ t('common.cancel') }}</button>
      <span v-else />
      <button type="button" class="press h-9 px-3 text-sm font-semibold text-destructive" data-testid="lock-sign-out" @click="askingOut = true">{{ t('shell.userMenu.signOut') }}</button>
    </div>
  </div>
</template>
