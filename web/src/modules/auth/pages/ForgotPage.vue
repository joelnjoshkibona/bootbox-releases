<script setup lang="ts">
import { PinInput } from '@/components/app/pin-input'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { ApiError, api } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

// Forgot password (prototype AuthView, forgot step; kit 2.6.3): POST /auth/forgot-password sends a 6-digit code to the
// email or phone, and answers the same whether or not an account matches, so the next step never says which. The same
// screen then takes the code, the new password and the password again (POST /auth/reset-password) and goes back to
// sign in. Nothing waits for a link.
const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()

const who = ref(auth.identifierHint)
const sent = ref(false)
const busy = ref(false)
const err = ref('')
const code = ref('')
const password = ref('')
const again = ref('')
const show = ref(false)
const minLength = ref(8)
const cooldown = ref(0)
let timer: ReturnType<typeof setInterval> | null = null
onBeforeUnmount(() => timer && clearInterval(timer))

// Recovery works by email or phone number (the endpoint's `channel`); a username cannot receive a code.
const channel = computed<'email' | 'phone' | null>(() => {
  const v = who.value.trim()
  return v.includes('@') ? 'email' : /^[+\d][\d\s]*$/.test(v) ? 'phone' : null
})

/** Prototype mask: a•••@domain for email, first four and last two characters otherwise. */
const mask = computed(() => {
  const v = who.value.trim()
  return v.includes('@') ? `${v[0]}•••@${v.split('@')[1]}` : v.length > 4 ? `${v.slice(0, 4)}•••${v.slice(-2)}` : v
})

// The server's password rule (PasswordPolicy), shown as a live checklist, as on the invitation page.
const rules = computed(() => [
  { key: 'length', ok: password.value.length >= minLength.value },
  { key: 'case', ok: /[a-z]/.test(password.value) && /[A-Z]/.test(password.value) },
  { key: 'number', ok: /\d/.test(password.value) },
  { key: 'symbol', ok: /[^A-Za-z0-9]/.test(password.value) },
])

function startCooldown() {
  cooldown.value = 60
  timer ??= setInterval(() => (cooldown.value = Math.max(0, cooldown.value - 1)), 1000)
}

async function send() {
  const r = await api<{ data?: { password_min_length?: number } }>('/auth/forgot-password', { method: 'POST', body: { channel: channel.value, recovery_identifier: who.value.trim() } })
  minLength.value = r?.data?.password_min_length ?? minLength.value
  startCooldown()
}

async function submit() {
  if (busy.value || !who.value.trim()) return
  if (!channel.value) return void (err.value = t('auth.forgot.needsContact'))
  err.value = ''
  busy.value = true
  try {
    await send()
    sent.value = true
  } catch (e) {
    err.value = e instanceof ApiError && e.status === 429 && e.message ? e.message : t('auth.forgot.failed')
  } finally {
    busy.value = false
  }
}

async function resend() {
  if (busy.value || cooldown.value > 0) return
  err.value = ''
  code.value = ''
  try {
    await send()
    toast(t('auth.forgot.resent'), t('auth.forgot.codeBody', { who: mask.value }), 'MailCheck')
  } catch (e) {
    err.value = e instanceof ApiError && e.status === 429 && e.message ? e.message : t('auth.forgot.failed')
  }
}

async function reset() {
  if (busy.value) return
  if (!rules.value.every((r) => r.ok)) return void (err.value = t('auth.forgot.weak'))
  if (password.value !== again.value) return void (err.value = t('auth.forgot.notSame'))
  err.value = ''
  busy.value = true
  try {
    await api('/auth/reset-password', { method: 'POST', body: { recovery_identifier: who.value.trim(), code: code.value, password: password.value, password_confirmation: again.value } })
    toast(t('auth.forgot.saved'), t('auth.forgot.savedBody'), 'KeyRound')
    await router.push({ name: 'login' })
  } catch (e) {
    const fields = e instanceof ApiError ? (e.errors ?? {}) : {}
    if (e instanceof ApiError && e.status === 429 && e.message) err.value = e.message
    else if ('code' in fields) {
      err.value = t('auth.forgot.wrongCode')
      code.value = ''
    } else if ('password' in fields) err.value = fields.password?.[0] ?? t('auth.forgot.weak')
    else err.value = t('auth.forgot.resetFailed')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="grid gap-5">
    <!-- 1. where to send the code -->
    <form v-if="!sent" class="grid gap-5" novalidate @submit.prevent="submit">
      <div><h1 class="text-2xl font-semibold tracking-tight">{{ t('auth.forgot.title') }}</h1><p class="mt-1 text-sm text-muted-foreground">{{ t('auth.forgot.subtitle') }}</p></div>
      <div class="grid gap-1.5"><label for="fp" class="text-sm font-medium">{{ t('auth.forgot.identifier') }}</label><Input id="fp" v-model="who" class="!h-10" autocomplete="username" /></div>
      <p v-if="err" class="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ err }}</p>
      <Button type="submit" class="!h-10" :disabled="!who.trim() || busy"><Icon v-if="busy" name="LoaderCircle" class="animate-spin" />{{ busy ? t('auth.forgot.sending') : t('auth.forgot.submit') }}</Button>
    </form>

    <!-- 2. the code and the new password, on the same screen: a code alone resets nothing -->
    <form v-else class="grid gap-5" novalidate @submit.prevent="reset">
      <div>
        <span class="grid h-11 w-11 place-items-center rounded-full bg-primary/10 text-primary"><Icon name="MailCheck" :size="20" /></span>
        <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ t('auth.forgot.codeTitle') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('auth.forgot.codeBody', { who: mask }) }}</p>
      </div>
      <div class="grid gap-1.5">
        <span class="text-sm font-medium">{{ t('auth.forgot.code') }}</span>
        <PinInput v-model="code" spread :invalid="!!err && code.length < 6" :disabled="busy" />
        <button type="button" class="inline-flex min-h-8 items-center justify-self-start text-sm font-medium text-primary underline-offset-4 hover:underline disabled:cursor-not-allowed disabled:text-muted-foreground disabled:no-underline" :disabled="cooldown > 0" @click="resend">{{ cooldown > 0 ? t('auth.forgot.resendIn', { s: cooldown }) : t('auth.forgot.resend') }}</button>
      </div>
      <div class="grid gap-1.5">
        <label for="fp-new" class="text-sm font-medium">{{ t('auth.forgot.newPassword') }}</label>
        <div class="relative">
          <Input id="fp-new" v-model="password" class="!h-10 pr-10" :type="show ? 'text' : 'password'" autocomplete="new-password" />
          <button type="button" class="absolute right-1 top-1/2 grid h-8 w-8 -translate-y-1/2 place-items-center rounded-md text-muted-foreground hover:text-foreground" :aria-label="show ? t('auth.login.hidePassword') : t('auth.login.showPassword')" @click="show = !show"><Icon :name="show ? 'EyeOff' : 'Eye'" :size="16" /></button>
        </div>
        <ul class="mt-1 grid gap-1 text-xs" :aria-label="t('auth.invite.rulesLabel')">
          <li v-for="r in rules" :key="r.key" class="flex items-center gap-1.5" :class="r.ok ? 'text-fa' : 'text-muted-foreground'"><Icon :name="r.ok ? 'CircleCheck' : 'Circle'" :size="13" />{{ t(`auth.invite.rules.${r.key}`, { n: minLength }) }}</li>
        </ul>
      </div>
      <div class="grid gap-1.5"><label for="fp-again" class="text-sm font-medium">{{ t('auth.forgot.again') }}</label><Input id="fp-again" v-model="again" class="!h-10" :type="show ? 'text' : 'password'" autocomplete="new-password" /></div>
      <p v-if="err" class="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ err }}</p>
      <Button type="submit" class="!h-10" :disabled="busy || code.length < 6 || !password || !again"><Icon v-if="busy" name="LoaderCircle" class="animate-spin" />{{ busy ? t('auth.forgot.saving') : t('auth.forgot.save') }}</Button>
    </form>

    <button type="button" class="inline-flex min-h-8 items-center justify-self-start text-sm font-medium text-primary underline-offset-4 hover:underline" @click="router.push({ name: 'login' })"><Icon name="ArrowLeft" :size="14" class="mr-1" />{{ t('auth.forgot.back') }}</button>
  </div>
</template>
