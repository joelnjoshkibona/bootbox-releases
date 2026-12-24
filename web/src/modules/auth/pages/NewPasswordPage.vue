<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { ApiError } from '@/app/lib/api'
import { accountSecurityApi, type NewPasswordState } from '@/app/lib/accountSecurityApi'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

/*
 * Where the emailed link to set a new password lands (an administrator's reset, or "It wasn't me"), signed in or not.
 * The account waits for a new password, so Forgot password cannot help: this page is the way back in. It checks the
 * link first, then asks for the new password twice with the rules ticked as they are met, as Forgot password does,
 * and goes to sign in. A link that no longer works says why, and that the administrator sends a new one.
 */
type Step = 'loading' | 'ready' | 'used' | 'expired' | 'invalid' | 'failed'

const STATE_ICON: Record<string, string> = { used: 'CircleCheck', expired: 'Clock', invalid: 'Link2Off', failed: 'WifiOff' }

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))
const step = ref<Step>('loading')
const minLength = ref(8)
const password = ref('')
const again = ref('')
const show = ref(false)
const busy = ref(false)
const err = ref('')

// The server's rule (its PasswordPolicy), shown as a live checklist, as on Forgot password and the invitation.
const rules = computed(() => [
  { key: 'length', ok: password.value.length >= minLength.value },
  { key: 'case', ok: /[a-z]/.test(password.value) && /[A-Z]/.test(password.value) },
  { key: 'number', ok: /\d/.test(password.value) },
  { key: 'symbol', ok: /[^A-Za-z0-9]/.test(password.value) },
])

async function load() {
  if (!token.value) return void (step.value = 'invalid')
  step.value = 'loading'
  try {
    const link = await accountSecurityApi.checkNewPassword(token.value)
    minLength.value = link.password_min_length ?? minLength.value
    step.value = link.state
  } catch {
    step.value = 'failed'
  }
}

async function save() {
  if (busy.value) return
  if (!rules.value.every((r) => r.ok)) return void (err.value = t('auth.forgot.weak'))
  if (password.value !== again.value) return void (err.value = t('auth.forgot.notSame'))
  err.value = ''
  busy.value = true
  try {
    await accountSecurityApi.setNewPassword(token.value, password.value, again.value)
    toast(t('auth.forgot.saved'), t('auth.forgot.savedBody'), 'KeyRound')
    await router.push({ name: 'login' })
  } catch (e) {
    const state = e instanceof ApiError ? (e.data as { state?: NewPasswordState } | null)?.state : undefined
    if (state && state !== 'ready') step.value = state // used in another tab, expired or replaced on the way
    else if (e instanceof ApiError && e.status === 429 && e.message) err.value = e.message
    else if (e instanceof ApiError && e.errors?.password?.length) err.value = e.errors.password[0]
    else err.value = t('auth.forgot.resetFailed')
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="grid gap-5" data-testid="new-password">
    <div v-if="step === 'loading'" class="flex items-center gap-2 text-sm text-muted-foreground" role="status"><Icon name="LoaderCircle" class="animate-spin" />{{ t('auth.newPassword.loading') }}</div>

    <form v-else-if="step === 'ready'" class="grid gap-5" novalidate @submit.prevent="save">
      <div>
        <span class="grid h-11 w-11 place-items-center rounded-full bg-primary/10 text-primary"><Icon name="KeyRound" :size="20" /></span>
        <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ t('auth.newPassword.title') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('auth.newPassword.subtitle') }}</p>
      </div>
      <div class="grid gap-1.5">
        <label for="np-new" class="text-sm font-medium">{{ t('auth.forgot.newPassword') }}</label>
        <div class="relative">
          <Input id="np-new" v-model="password" class="!h-10 pr-10" :type="show ? 'text' : 'password'" autocomplete="new-password" />
          <button type="button" class="absolute right-1 top-1/2 grid h-8 w-8 -translate-y-1/2 place-items-center rounded-md text-muted-foreground hover:text-foreground" :aria-label="show ? t('auth.login.hidePassword') : t('auth.login.showPassword')" @click="show = !show"><Icon :name="show ? 'EyeOff' : 'Eye'" :size="16" /></button>
        </div>
        <ul class="mt-1 grid gap-1 text-xs" :aria-label="t('auth.invite.rulesLabel')">
          <li v-for="r in rules" :key="r.key" class="flex items-center gap-1.5" :class="r.ok ? 'text-fa' : 'text-muted-foreground'"><Icon :name="r.ok ? 'CircleCheck' : 'Circle'" :size="13" />{{ t(`auth.invite.rules.${r.key}`, { n: minLength }) }}</li>
        </ul>
      </div>
      <div class="grid gap-1.5"><label for="np-again" class="text-sm font-medium">{{ t('auth.forgot.again') }}</label><Input id="np-again" v-model="again" class="!h-10" :type="show ? 'text' : 'password'" autocomplete="new-password" /></div>
      <p v-if="err" class="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ err }}</p>
      <Button type="submit" class="!h-10" :disabled="busy || !password || !again"><Icon v-if="busy" name="LoaderCircle" class="animate-spin" />{{ busy ? t('auth.forgot.saving') : t('auth.forgot.save') }}</Button>
    </form>

    <!-- why the link does not work, and what to do -->
    <template v-else>
      <span class="grid h-11 w-11 place-items-center rounded-full" :class="step === 'used' ? 'bg-primary/10 text-primary' : 'bg-destructive/10 text-destructive'"><Icon :name="STATE_ICON[step]" :size="20" /></span>
      <div><h1 class="text-2xl font-semibold tracking-tight">{{ t(`auth.newPassword.${step}.title`) }}</h1><p class="mt-1 text-sm text-muted-foreground">{{ t(`auth.newPassword.${step}.body`) }}</p></div>
      <Button v-if="step === 'failed'" class="!h-10" @click="load">{{ t('auth.invite.retry') }}</Button>
      <button type="button" class="inline-flex min-h-8 items-center justify-self-start text-sm font-medium text-primary underline-offset-4 hover:underline" @click="router.push({ name: 'login' })"><Icon name="ArrowLeft" :size="14" class="mr-1" />{{ t('auth.forgot.back') }}</button>
    </template>
  </div>
</template>
