<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { PinInput } from '@/components/app/pin-input'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useSignIn } from '@/modules/auth/pages/useSignIn'
import { motionShake } from '@/components/app/motion'

// Second step: authenticator code, or for email OTP the same six boxes with a Resend. A recovery
// code is only offered for the authenticator. "Remember this device" skips this step for 30 days.
const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const { carry, finish } = useSignIn()

const isEmail = computed(() => auth.pending?.next === 'email_otp')
/** another backend may send shorter codes, or have no recovery codes. */
const codeLength = computed(() => auth.pending?.code_length ?? 6)
const canRecover = computed(() => !isEmail.value && auth.pending?.recovery !== false)
const code = ref('')
const recovery = ref(false)
const rec = ref('')
const trust = ref(true)
const busy = ref(false)
const err = ref('')
const resending = ref(false)
const pin = ref<InstanceType<typeof PinInput> | null>(null)

const subtitle = computed(() => (recovery.value ? t('auth.twofa.subtitleRecovery') : isEmail.value ? t('auth.twofa.subtitleEmail', { n: codeLength.value }) : t('auth.twofa.subtitleTotp', { n: codeLength.value })))

watch(code, (v) => {
  if (v) err.value = ''
})

onMounted(() => nextTick(() => pin.value?.focus(0)))

function reset() {
  code.value = ''
  nextTick(() => pin.value?.focus(0))
}

function failure(e: unknown): string {
  if (e instanceof ApiError) {
    if (e.status === 410 || e.status === 419) return 'expired'
    if (e.status === 429) return e.message || t('auth.twofa.failed')
    if (e.status === 422 || e.status === 401) return recovery.value ? t('auth.twofa.wrongRecovery') : isEmail.value ? t('auth.twofa.wrongEmailCode') : t('auth.twofa.wrongCode')
  }
  return t('auth.twofa.failed')
}

async function submit(done?: string) {
  if (busy.value) return
  const value = done ?? code.value
  if (!recovery.value && value.length < codeLength.value) return
  if (recovery.value && !rec.value.trim()) return
  err.value = ''
  busy.value = true
  try {
    const open = await auth.confirm(recovery.value ? { recovery_code: rec.value.trim(), remember_device: trust.value } : { code: value, remember_device: trust.value })
    await finish(open)
  } catch (e) {
    const msg = failure(e)
    if (msg === 'expired') {
      toast(t('auth.twofa.expired'), '', 'CircleAlert')
      auth.pending = null
      await router.replace({ name: 'login', query: carry() })
      return
    }
    err.value = msg
    if (!recovery.value) reset()
    // a refused code shakes the boxes (or the recovery field) once
    void nextTick(() => motionShake(recovery.value ? document.getElementById('rc')?.closest('.grid') : document.querySelector('[data-pin-input]')))
  } finally {
    busy.value = false
  }
}

async function resend() {
  if (resending.value) return
  resending.value = true
  try {
    await auth.resend()
    toast(t('auth.twofa.resent'), t('auth.twofa.resentBody', { email: auth.pending?.masked_email ?? '' }), 'MailCheck')
    reset()
  } catch {
    err.value = t('auth.twofa.resendFailed')
  } finally {
    resending.value = false
  }
}

function toggleRecovery() {
  recovery.value = !recovery.value
  err.value = ''
  if (!recovery.value) nextTick(() => pin.value?.focus(0))
}

function back() {
  auth.pending = null
  void router.push({ name: 'login', query: carry() })
}
</script>

<template>
  <form class="grid gap-5" @submit.prevent="submit()">
    <div>
      <span class="grid h-11 w-11 place-items-center rounded-full bg-primary/10 text-primary"><Icon :name="isEmail && !recovery ? 'MailCheck' : 'ShieldCheck'" :size="20" /></span>
      <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ t('auth.twofa.title') }}</h1>
      <p class="mt-1 text-sm text-muted-foreground">{{ subtitle }}</p>
    </div>
    <PinInput v-if="!recovery" ref="pin" v-model="code" :length="codeLength" spread :invalid="!!err" :disabled="busy" @complete="submit" />
    <div v-else class="grid gap-1.5"><label for="rc" class="text-sm font-medium">{{ t('auth.twofa.recoveryLabel') }}</label><Input id="rc" v-model="rec" class="!h-10 font-mono uppercase tracking-widest" :placeholder="t('auth.twofa.recoveryPlaceholder')" /></div>
    <p v-if="isEmail && !recovery" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm text-muted-foreground">
      <span>{{ t('auth.twofa.sentTo', { email: auth.pending?.masked_email ?? '' }) }}</span>
      <button type="button" class="inline-flex min-h-8 items-center font-medium text-primary underline-offset-4 hover:underline" :disabled="resending" @click="resend">{{ resending ? t('auth.twofa.resending') : t('auth.twofa.resend') }}</button>
    </p>
    <p v-if="err" class="flex items-center gap-1.5 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="14" />{{ err }}</p>
    <label class="flex min-h-8 items-center gap-2 text-sm"><Checkbox v-model="trust" />{{ t('auth.twofa.trust') }}</label>
    <Button type="submit" class="!h-10" :disabled="busy"><Icon v-if="busy" name="LoaderCircle" class="animate-spin" />{{ busy ? t('auth.twofa.verifying') : t('auth.twofa.verify') }}</Button>
    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
      <button v-if="canRecover" type="button" class="inline-flex min-h-8 items-center font-medium text-primary underline-offset-4 hover:underline" @click="toggleRecovery">{{ recovery ? t('auth.twofa.useAuthenticator') : t('auth.twofa.useRecovery') }}</button>
      <span v-else></span>
      <button type="button" class="inline-flex min-h-8 items-center text-muted-foreground hover:text-foreground" @click="back">{{ t('auth.twofa.back') }}</button>
    </div>
  </form>
</template>
