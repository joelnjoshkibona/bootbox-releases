<script setup lang="ts">
import { ApiError } from '@/app/lib/api'
import { backend } from '@/app/backend'
import { toast } from '@/components/app/toast'
import OtpBoxes from '@/components/ui/OtpBoxes.vue'
import { useAuthStore } from '@/app/stores/auth'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import Btn from '@/components/ui/Btn.vue'
import AuthShell from './AuthShell.vue'

/**
 * Forgot password (phone kit; kit 2.6.3): a code or link goes to the email or phone number; the answer is the same whether
 * or not it matches an account. A backend with a reset by code (sendResetCode / resetPassword; the kit's own API) asks for
 * the code, the new password with its rules and the password again here, then goes back to sign in.
 */
const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const who = ref(auth.identifierHint)
const sent = ref(false)
const busy = ref(false)
const err = ref('')
const byCode = !!backend().sendResetCode && !!backend().resetPassword
const masked = ref('')
const codeLength = ref(6)
const code = ref('')
const password = ref('')
const again = ref('')
const minLength = ref(8)
// the API's password rule (PasswordPolicy), as a live checklist; a backend that does not say its length gets 8
const rules = computed(() => [
  { key: 'length', ok: password.value.length >= minLength.value },
  { key: 'case', ok: /[a-z]/.test(password.value) && /[A-Z]/.test(password.value) },
  { key: 'number', ok: /\d/.test(password.value) },
  { key: 'symbol', ok: /[^A-Za-z0-9]/.test(password.value) },
])
const channel = computed<'email' | 'phone' | null>(() => (who.value.includes('@') ? 'email' : /^[+\d][\d\s]*$/.test(who.value.trim()) ? 'phone' : null))

async function sendCode() {
  const r = await backend().sendResetCode!(who.value.trim())
  masked.value = r?.masked_phone ?? ''
  codeLength.value = r?.code_length ?? 6
  minLength.value = r?.password_min_length ?? minLength.value
}

async function resend() {
  if (busy.value) return
  err.value = ''
  code.value = ''
  try {
    await sendCode()
    toast(t('auth.forgot.resent'), '', 'MailCheck')
  } catch (e) {
    err.value = e instanceof ApiError && e.status === 429 && e.message ? e.message : t('auth.forgot.failed')
  }
}

async function submit() {
  if (busy.value || !who.value.trim()) return
  if (!channel.value) return void (err.value = t('auth.forgot.needsContact'))
  err.value = ''
  busy.value = true
  try {
    if (byCode) await sendCode()
    else await backend().forgotPassword(channel.value!, who.value.trim())
    sent.value = true
  } catch (e) {
    err.value = e instanceof ApiError && e.status === 429 && e.message ? e.message : t('auth.forgot.failed')
  } finally {
    busy.value = false
  }
}

async function reset() {
  if (busy.value || code.value.length < codeLength.value) return
  if (!rules.value.every((r) => r.ok)) return void (err.value = t('auth.forgot.weak'))
  if (password.value !== again.value) return void (err.value = t('auth.forgot.notSame'))
  err.value = ''
  busy.value = true
  try {
    await backend().resetPassword!(who.value.trim(), code.value, password.value)
    toast(t('auth.forgot.saved'), '', 'KeyRound')
    await router.replace('/login')
  } catch (e) {
    // the API names the field it refused: a wrong or used code, or a password its rule turned down
    const fields = e instanceof ApiError ? e.errors : {}
    if (e instanceof ApiError && e.status === 429 && e.message) err.value = e.message
    else if (fields.password?.[0]) err.value = fields.password[0]
    else if (e instanceof ApiError && (e.status === 422 || e.status === 401)) {
      err.value = t('auth.forgot.wrongCode')
      code.value = ''
    } else err.value = t('auth.forgot.failed')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AuthShell :title="sent ? (byCode ? t('auth.forgot.codeTitle') : t('auth.forgot.sentTitle')) : t('auth.forgot.title')" :sub="sent ? undefined : t('auth.forgot.subtitle')">
    <form v-if="!sent" class="grid gap-4" novalidate @submit.prevent="submit">
      <label class="grid gap-1.5 text-sm font-medium">{{ t('auth.forgot.identifier') }}<input v-model="who" type="text" autocomplete="username" autocapitalize="none" class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-sm outline-none focus-visible:ring-1 focus-visible:ring-ring" /></label>
      <p v-if="err" class="text-sm text-destructive" role="alert">{{ err }}</p>
      <Btn full :disabled="!who.trim() || busy" @click="submit">{{ busy ? t('auth.forgot.sending') : t('auth.forgot.submit') }}</Btn>
    </form>
    <form v-else-if="byCode" class="grid gap-4" novalidate @submit.prevent="reset">
      <p class="text-center text-sm text-muted-foreground">{{ t('auth.forgot.codeBody', { phone: masked || who.trim() }) }}</p>
      <OtpBoxes v-model="code" :length="codeLength" :label="t('auth.forgot.code')" />
      <button type="button" class="justify-self-center text-sm font-medium text-primary" :disabled="busy" @click="resend">{{ t('auth.forgot.resend') }}</button>
      <label class="grid gap-1.5 text-sm font-medium">{{ t('auth.forgot.newPassword') }}<input v-model="password" type="password" autocomplete="new-password" class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-sm outline-none focus-visible:ring-1 focus-visible:ring-ring" /></label>
      <ul class="grid gap-1 text-xs" :aria-label="t('auth.invite.rulesLabel')">
        <li v-for="r in rules" :key="r.key" class="flex items-center gap-1.5" :class="r.ok ? 'text-foreground' : 'text-muted-foreground'"><span aria-hidden="true">{{ r.ok ? '✓' : '○' }}</span>{{ t(`auth.forgot.rule.${r.key}`, { n: minLength }) }}</li>
      </ul>
      <label class="grid gap-1.5 text-sm font-medium">{{ t('auth.forgot.again') }}<input v-model="again" type="password" autocomplete="new-password" class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-sm outline-none focus-visible:ring-1 focus-visible:ring-ring" /></label>
      <p v-if="err" class="text-sm text-destructive" role="alert">{{ err }}</p>
      <Btn full :disabled="busy || code.length < codeLength || !password || !again" @click="reset">{{ busy ? t('auth.forgot.saving') : t('auth.forgot.save') }}</Btn>
    </form>
    <p v-else class="text-center text-sm text-muted-foreground">{{ t('auth.forgot.sentBody', { who: who.trim() }) }}</p>
    <button type="button" class="mt-4 w-full text-center text-sm font-medium text-primary" @click="router.replace('/login')">{{ t('auth.forgot.back') }}</button>
  </AuthShell>
</template>
