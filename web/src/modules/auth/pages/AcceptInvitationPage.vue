<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { PinInput } from '@/components/app/pin-input'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { ApiError } from '@/app/lib/api'
import { invitationApi, type InvitationInfo } from '@/app/lib/invitationApi'
import { useAuthStore } from '@/app/stores/auth'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import SignInMethods from '@/modules/auth/pages/SignInMethods.vue'

// Accept invitation (not in the prototype, built like the Reset your password step). The emailed link carries the
// token: look it up, send a code to the invited contact (skipped when no channel can carry one), then choose a
// password. The user signs in afterwards, so the organization's 2FA rule applies as usual.
type Step = 'loading' | 'intro' | 'code' | 'password' | 'done' | 'used' | 'expired' | 'invalid' | 'failed'

const STATE_ICON: Record<string, string> = { done: 'CircleCheck', used: 'UserCheck', expired: 'Clock', invalid: 'Link2Off', failed: 'WifiOff' }

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))
const step = ref<Step>('loading')
const info = ref<InvitationInfo | null>(null)
const contact = ref('')
const ticket = ref('')
const code = ref('')
const password = ref('')
const show = ref(false)
const busy = ref(false)
const err = ref('')
const cooldown = ref(0)
const pin = ref<InstanceType<typeof PinInput> | null>(null)
let timer: ReturnType<typeof setInterval> | null = null

// The server's rule (its PasswordPolicy: the minimum length from Settings, mixed case, a number, a symbol), shown as a
// live checklist.
const minLength = computed(() => info.value?.password_min_length ?? 8)
const rules = computed(() => [
  { key: 'length', ok: password.value.length >= minLength.value },
  { key: 'case', ok: /[a-z]/.test(password.value) && /[A-Z]/.test(password.value) },
  { key: 'number', ok: /\d/.test(password.value) },
  { key: 'symbol', ok: /[^A-Za-z0-9]/.test(password.value) },
])
const strong = computed(() => rules.value.every((r) => r.ok))

const title = computed(() => (info.value?.organization ? t('auth.invite.title', { org: info.value.organization }) : t('auth.invite.titleNoOrg')))
const intro = computed(() => (info.value?.inviter ? t('auth.invite.invitedBy', { inviter: info.value.inviter }) : t('auth.invite.invited')))

watch(code, (v) => {
  if (v) err.value = ''
})

function startCooldown() {
  cooldown.value = 60
  timer ??= setInterval(() => (cooldown.value = Math.max(0, cooldown.value - 1)), 1000)
}

async function load() {
  if (!token.value) return void (step.value = 'invalid')
  step.value = 'loading'
  try {
    info.value = await invitationApi.lookup(token.value)
    step.value = info.value.state === 'valid' ? 'intro' : info.value.state
  } catch {
    step.value = 'failed'
  }
}

/** The link stopped working on the way (used in another tab, or expired): look it up again to show why. */
async function stillValid(): Promise<boolean> {
  const now = await invitationApi.lookup(token.value).catch(() => null)
  if (now && now.state !== 'valid') {
    step.value = now.state
    return false
  }
  return true
}

async function start() {
  if (busy.value) return
  err.value = ''
  busy.value = true
  try {
    const out = await invitationApi.start(token.value)
    if (out.ticket) {
      ticket.value = out.ticket
      step.value = 'password'
      return
    }
    contact.value = out.contact ?? info.value?.contact ?? ''
    step.value = 'code'
    startCooldown()
  } catch (e) {
    if (!(await stillValid())) return
    err.value = e instanceof ApiError && e.status === 429 ? t('auth.invite.tooMany') : t('auth.invite.sendFailed')
  } finally {
    busy.value = false
  }
  if (step.value === 'code') focusCode()
}

/** After busy clears: the boxes are disabled while a request runs, and a disabled box cannot take focus. */
function focusCode() {
  void nextTick(() => pin.value?.focus(0))
}

async function checkCode(done?: string) {
  const value = done ?? code.value
  if (busy.value || value.length < 6) return
  err.value = ''
  busy.value = true
  try {
    ticket.value = await invitationApi.checkCode(token.value, value)
    step.value = 'password'
  } catch (e) {
    if (!(await stillValid())) return
    err.value = e instanceof ApiError && e.status === 422 ? t('auth.invite.wrongCode') : e instanceof ApiError && e.status === 429 ? t('auth.invite.tooMany') : t('auth.invite.checkFailed')
    code.value = ''
  } finally {
    busy.value = false
  }
  if (step.value === 'code') focusCode()
}

async function resend() {
  if (busy.value || cooldown.value > 0) return
  try {
    await invitationApi.resend(token.value)
    toast(t('auth.invite.resent'), t('auth.invite.sentTo', { contact: contact.value }), 'MailCheck')
    startCooldown()
  } catch (e) {
    err.value = e instanceof ApiError && e.status === 429 ? t('auth.invite.wait') : t('auth.invite.sendFailed')
  }
}

async function save() {
  if (busy.value) return
  if (!strong.value) return void (err.value = t('auth.invite.weak'))
  err.value = ''
  busy.value = true
  try {
    await invitationApi.setPassword(token.value, ticket.value, password.value)
    step.value = 'done'
  } catch (e) {
    if (e instanceof ApiError && e.errors?.password?.length) err.value = e.errors.password[0]
    else if (e instanceof ApiError && e.status === 422) {
      // The 10-minute ticket ran out (or the link went): confirm again from the start.
      if (await stillValid()) {
        step.value = 'intro'
        err.value = t('auth.invite.ticketExpired')
      }
    } else err.value = t('auth.invite.saveFailed')
  } finally {
    busy.value = false
  }
}

function signIn() {
  auth.identifierHint = info.value?.sign_in_as ?? ''
  void router.push({ name: 'login' })
}

onMounted(load)
onBeforeUnmount(() => {
  if (timer) clearInterval(timer)
})
</script>

<template>
  <div class="grid gap-5">
    <div v-if="step === 'loading'" class="flex items-center gap-2 text-sm text-muted-foreground" role="status"><Icon name="LoaderCircle" class="animate-spin" />{{ t('auth.invite.loading') }}</div>

    <!-- 1. who invited, where the code goes -->
    <form v-else-if="step === 'intro'" class="grid gap-5" novalidate @submit.prevent="start">
      <div>
        <span class="grid h-11 w-11 place-items-center rounded-full bg-primary/10 text-primary"><Icon name="UserPlus" :size="20" /></span>
        <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ title }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ intro }} {{ info?.channel === 'none' ? t('auth.invite.noCode') : t('auth.invite.codeTo', { contact: info?.contact ?? '' }) }}</p>
      </div>
      <p v-if="err" class="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ err }}</p>
      <Button type="submit" class="!h-10" :disabled="busy"><Icon v-if="busy" name="LoaderCircle" class="animate-spin" />{{ busy ? t('auth.invite.sending') : info?.channel === 'none' ? t('auth.invite.continue') : t('auth.invite.sendCode') }}</Button>
      <SignInMethods :disabled="busy" />
    </form>

    <!-- 2. the code -->
    <form v-else-if="step === 'code'" class="grid gap-5" @submit.prevent="checkCode()">
      <div>
        <span class="grid h-11 w-11 place-items-center rounded-full bg-primary/10 text-primary"><Icon name="MailCheck" :size="20" /></span>
        <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ t('auth.invite.codeTitle') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ info?.channel === 'sms' ? t('auth.invite.codeSubtitleSms') : t('auth.invite.codeSubtitle') }}</p>
      </div>
      <PinInput ref="pin" v-model="code" spread :invalid="!!err" :disabled="busy" @complete="checkCode" />
      <p class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm text-muted-foreground">
        <span>{{ t('auth.invite.sentTo', { contact }) }}</span>
        <button type="button" class="inline-flex min-h-8 items-center font-medium text-primary underline-offset-4 hover:underline disabled:cursor-not-allowed disabled:text-muted-foreground disabled:no-underline" :disabled="cooldown > 0" @click="resend">{{ cooldown > 0 ? t('auth.invite.resendIn', { s: cooldown }) : t('auth.invite.resend') }}</button>
      </p>
      <p v-if="err" class="flex items-center gap-1.5 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="14" />{{ err }}</p>
      <Button type="submit" class="!h-10" :disabled="busy || code.length < 6"><Icon v-if="busy" name="LoaderCircle" class="animate-spin" />{{ busy ? t('auth.invite.checking') : t('auth.invite.verify') }}</Button>
    </form>

    <!-- 3. the password -->
    <form v-else-if="step === 'password'" class="grid gap-5" novalidate @submit.prevent="save">
      <div>
        <span class="grid h-11 w-11 place-items-center rounded-full bg-primary/10 text-primary"><Icon name="KeyRound" :size="20" /></span>
        <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ t('auth.invite.passwordTitle') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('auth.invite.passwordSubtitle') }}</p>
      </div>
      <div class="grid gap-1.5">
        <label for="ai-pw" class="text-sm font-medium">{{ t('auth.invite.password') }}</label>
        <div class="relative">
          <Input id="ai-pw" v-model="password" class="!h-10 pr-10" :type="show ? 'text' : 'password'" autocomplete="new-password" />
          <button type="button" class="absolute right-1 top-1/2 grid h-8 w-8 -translate-y-1/2 place-items-center rounded-md text-muted-foreground hover:text-foreground" :aria-label="show ? t('auth.login.hidePassword') : t('auth.login.showPassword')" @click="show = !show"><Icon :name="show ? 'EyeOff' : 'Eye'" :size="16" /></button>
        </div>
        <ul class="mt-1 grid gap-1 text-xs" :aria-label="t('auth.invite.rulesLabel')">
          <li v-for="r in rules" :key="r.key" class="flex items-center gap-1.5" :class="r.ok ? 'text-fa' : 'text-muted-foreground'"><Icon :name="r.ok ? 'CircleCheck' : 'Circle'" :size="13" />{{ t(`auth.invite.rules.${r.key}`, { n: minLength }) }}</li>
        </ul>
      </div>
      <p v-if="err" class="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ err }}</p>
      <Button type="submit" class="!h-10" :disabled="busy"><Icon v-if="busy" name="LoaderCircle" class="animate-spin" />{{ busy ? t('auth.invite.saving') : t('auth.invite.save') }}</Button>
    </form>

    <!-- 4. done, or why the link does not work -->
    <template v-else>
      <span class="grid h-11 w-11 place-items-center rounded-full" :class="step === 'done' || step === 'used' ? 'bg-primary/10 text-primary' : 'bg-destructive/10 text-destructive'"><Icon :name="STATE_ICON[step]" :size="20" /></span>
      <div><h1 class="text-2xl font-semibold tracking-tight">{{ t(`auth.invite.${step}.title`) }}</h1><p class="mt-1 text-sm text-muted-foreground">{{ t(`auth.invite.${step}.body`, { who: info?.sign_in_as ?? '' }) }}</p></div>
      <Button v-if="step === 'done' || step === 'used'" class="!h-10" @click="signIn">{{ t('auth.invite.signIn') }}</Button>
      <Button v-else-if="step === 'failed'" class="!h-10" @click="load">{{ t('auth.invite.retry') }}</Button>
      <button v-if="step !== 'done' && step !== 'used'" type="button" class="inline-flex min-h-8 items-center justify-self-start text-sm font-medium text-primary underline-offset-4 hover:underline" @click="router.push({ name: 'login' })"><Icon name="ArrowLeft" :size="14" class="mr-1" />{{ t('auth.forgot.back') }}</button>
    </template>
  </div>
</template>
