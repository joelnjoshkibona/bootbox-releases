<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { ApiError } from '@/app/lib/api'
import { useSignIn } from '@/modules/auth/pages/useSignIn'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import Btn from '@/components/ui/Btn.vue'
import OtpBoxes from '@/components/ui/OtpBoxes.vue'
import AuthShell from './AuthShell.vue'

/**
 * The second step (phone kit TwoStep, for any backend): boxes for an authenticator, emailed or SMS code (the
 * length from the step), a recovery code where the backend allows one, resend with a countdown, remember this phone for 30 days.
 */
const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const { carry, finish } = useSignIn()
const isEmail = computed(() => auth.pending?.next === 'email_otp')
const isSms = computed(() => auth.pending?.next === 'sms_code')
/** A code that was sent (email or SMS) can be sent again; an authenticator's cannot. */
const sent = computed(() => isEmail.value || isSms.value)
const len = computed(() => auth.pending?.code_length ?? 6)
const canRecover = computed(() => auth.pending?.next === 'totp' && auth.pending?.recovery !== false)
/** resend waits 60 seconds between codes. */
const wait = ref(sent.value ? 60 : 0)
const tick = setInterval(() => wait.value > 0 && wait.value--, 1000)
onBeforeUnmount(() => clearInterval(tick))
const code = ref('')
const recovery = ref(false)
const rec = ref('')
const trust = ref(true)
const busy = ref(false)
const err = ref('')
const resending = ref(false)
const boxes = ref<InstanceType<typeof OtpBoxes> | null>(null)
onMounted(() => boxes.value?.focus())

function failure(e: unknown): string {
  if (e instanceof ApiError) {
    if (e.status === 410 || e.status === 419) return 'expired'
    if (e.status === 429) return e.message || t('auth.twofa.failed')
    if (e.status === 422 || e.status === 401) return recovery.value ? t('auth.twofa.wrongRecovery') : sent.value ? t('auth.twofa.wrongEmailCode') : t('auth.twofa.wrongCode')
  }
  return t('auth.twofa.failed')
}

async function submit(done?: string) {
  const value = done ?? code.value
  if (busy.value || (!recovery.value && value.length < len.value) || (recovery.value && !rec.value.trim())) return
  err.value = ''
  busy.value = true
  try {
    await finish(await auth.confirm(recovery.value ? { recovery_code: rec.value.trim(), remember_device: trust.value } : { code: value, remember_device: trust.value }))
  } catch (e) {
    const msg = failure(e)
    if (msg === 'expired') {
      toast(t('auth.twofa.expired'), '', 'CircleAlert')
      auth.pending = null
      await router.replace({ name: 'login', query: carry() })
      return
    }
    err.value = msg
    code.value = ''
    boxes.value?.focus()
  } finally {
    busy.value = false
  }
}

async function resend() {
  if (resending.value || wait.value > 0) return
  resending.value = true
  try {
    await auth.resend()
    wait.value = 60
    toast(t('auth.twofa.resent'), t('auth.twofa.resentBody', { email: auth.pending?.masked_email ?? auth.pending?.masked_phone ?? '' }), isSms.value ? 'MessageSquare' : 'MailCheck')
  } catch {
    err.value = t('auth.twofa.resendFailed')
  } finally {
    resending.value = false
  }
}
</script>

<template>
  <AuthShell :title="t('auth.twofa.title')" :sub="recovery ? t('auth.twofa.subtitleRecovery') : isSms ? t('auth.twofa.subtitleSms', { n: len }) : isEmail ? t('auth.twofa.subtitleEmail') : t('auth.twofa.subtitleTotp')">
    <p v-if="isEmail && auth.pending?.masked_email && !recovery" class="-mt-3 mb-4 text-center text-xs text-muted-foreground">{{ t('auth.twofa.sentTo', { email: auth.pending.masked_email }) }}</p>
    <p v-if="isSms && auth.pending?.masked_phone" class="-mt-3 mb-4 text-center text-xs text-muted-foreground">{{ t('auth.twofa.sentToPhone', { phone: auth.pending.masked_phone }) }}</p>
    <div class="mb-4">
      <OtpBoxes v-if="!recovery" ref="boxes" v-model="code" :length="len" :label="t('auth.twofa.title')" @done="submit" />
      <input v-else v-model="rec" :placeholder="t('auth.twofa.recoveryPlaceholder')" :aria-label="t('auth.twofa.recoveryLabel')" autocapitalize="characters" class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 font-mono text-sm shadow-sm outline-none focus-visible:ring-1 focus-visible:ring-ring" />
    </div>
    <p v-if="err" class="mb-3 text-center text-sm text-destructive" role="alert">{{ err }}</p>
    <label class="mb-4 flex items-center justify-center gap-2 text-sm text-muted-foreground"><input v-model="trust" type="checkbox" class="h-4 w-4 rounded border-input" />{{ t('auth.twofa.trust') }}</label>
    <Btn full :disabled="busy || (!recovery && code.length < len) || (recovery && !rec.trim())" @click="submit()">{{ busy ? t('auth.twofa.verifying') : t('auth.twofa.verify') }}</Btn>
    <button v-if="sent && !recovery" type="button" class="mt-3 w-full text-center text-sm text-muted-foreground" :disabled="resending || wait > 0" @click="resend">{{ resending ? t('auth.twofa.resending') : wait > 0 ? t('auth.twofa.resendIn', { s: wait }) : t('auth.twofa.resend') }}</button>
    <button v-if="canRecover" type="button" class="mt-3 w-full text-center text-sm font-medium text-primary" @click="recovery = !recovery">{{ recovery ? t('auth.twofa.useAuthenticator') : t('auth.twofa.useRecovery') }}</button>
    <button type="button" class="mt-2 w-full text-center text-xs text-muted-foreground" @click="router.replace({ name: 'login', query: carry() })">{{ t('auth.twofa.back') }}</button>
  </AuthShell>
</template>
