<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { ApiError } from '@/app/lib/api'
import { accountSecurityApi, type SignInAlert, type SignInAlertAction } from '@/app/lib/accountSecurityApi'
import { formatStamp } from '@/app/lib/queue'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

/*
 * Where a sign-in email's links land, signed in or not. It shows the sign-in and asks before acting, because mail
 * programs open links on their own to check them: "Sign this device out" ends that sign-in and forgets its device;
 * "It wasn't me" signs out every device, forgets them all and emails a link to set a new password. A link works once.
 */
type Step = 'loading' | 'ask' | 'done' | 'used' | 'expired' | 'invalid' | 'failed'

const STATE_ICON: Record<string, string> = { done: 'CircleCheck', used: 'CircleCheck', expired: 'Clock', invalid: 'Link2Off', failed: 'WifiOff' }
const STATE_TEXT: Record<string, string> = { used: 'used', expired: 'expired', invalid: 'invalid', failed: 'failedLoad' }

const { t, locale } = useI18n()
const route = useRoute()
const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))
const action = ref<SignInAlertAction>(route.query.do === 'not_me' ? 'not_me' : 'sign_out')
const step = ref<Step>('loading')
const alert = ref<SignInAlert | null>(null)
const busy = ref(false)
const textKey = computed(() => (step.value === 'done' ? `done_${action.value}` : (STATE_TEXT[step.value] ?? 'invalid')))
const err = ref('')

const rows = computed(() => {
  const a = alert.value
  if (!a) return []
  return [
    { key: 'when', value: formatStamp(a.signed_in_at, locale.value) },
    { key: 'ip', value: a.ip || '–' },
    { key: 'place', value: a.place || t('auth.signInAlert.placeUnknown') },
    { key: 'device', value: a.device_name || '–' },
    { key: 'trusted', value: a.trusted ? t('auth.signInAlert.trustedYes') : t('auth.signInAlert.trustedNo') },
  ]
})

onMounted(async () => {
  if (!token.value) {
    step.value = 'invalid'
    return
  }
  try {
    alert.value = await accountSecurityApi.signInAlert(token.value)
    step.value = alert.value.state === 'valid' ? 'ask' : alert.value.state
  } catch {
    step.value = 'failed'
  }
})

async function act() {
  err.value = ''
  busy.value = true
  try {
    await accountSecurityApi.actOnSignInAlert(token.value, action.value)
    step.value = 'done'
  } catch (e) {
    err.value = e instanceof ApiError ? e.message : t('auth.signInAlert.failed')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="grid gap-5" data-testid="sign-in-alert">
    <div v-if="step === 'loading'" class="flex items-center gap-2 text-sm text-muted-foreground" role="status"><Icon name="LoaderCircle" class="animate-spin" />{{ t('auth.signInAlert.loading') }}</div>

    <form v-else-if="step === 'ask'" class="grid gap-5" @submit.prevent="act">
      <div>
        <span class="grid h-11 w-11 place-items-center rounded-full bg-destructive/10 text-destructive"><Icon name="ShieldAlert" :size="20" /></span>
        <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ t('auth.signInAlert.title') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('auth.signInAlert.subtitle') }}</p>
      </div>
      <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 rounded-md border bg-muted/40 p-3 text-sm">
        <template v-for="r in rows" :key="r.key">
          <dt class="text-muted-foreground">{{ t(`auth.signInAlert.${r.key}`) }}</dt>
          <dd class="min-w-0 break-words">{{ r.value }}</dd>
        </template>
      </dl>
      <fieldset class="grid gap-2">
        <legend class="mb-1 text-sm font-medium">{{ t('auth.signInAlert.choose') }}</legend>
        <label v-for="a in (['sign_out', 'not_me'] as const)" :key="a" class="flex cursor-pointer items-start gap-3 rounded-md border p-3 has-[:checked]:border-primary has-[:checked]:bg-primary/5">
          <input v-model="action" type="radio" name="sign-in-alert-action" :value="a" class="mt-1" />
          <span>
            <span class="block text-sm font-medium">{{ t(`auth.signInAlert.${a}.label`) }}</span>
            <span class="block text-xs text-muted-foreground">{{ t(`auth.signInAlert.${a}.hint`) }}</span>
          </span>
        </label>
      </fieldset>
      <p v-if="err" class="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ err }}</p>
      <Button type="submit" class="!h-10" :variant="action === 'not_me' ? 'destructive' : 'default'" :disabled="busy"><Icon v-if="busy" name="LoaderCircle" class="animate-spin" />{{ t(`auth.signInAlert.${action}.button`) }}</Button>
    </form>

    <div v-else class="grid gap-4">
      <span class="grid h-11 w-11 place-items-center rounded-full bg-primary/10 text-primary"><Icon :name="STATE_ICON[step]" :size="20" /></span>
      <div>
        <h1 class="text-2xl font-semibold tracking-tight">{{ t(`auth.signInAlert.${textKey}.title`) }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ t(`auth.signInAlert.${textKey}.body`) }}</p>
      </div>
      <RouterLink :to="{ name: 'login' }" class="text-sm font-medium text-primary underline-offset-4 hover:underline">{{ t('auth.signInAlert.toSignIn') }}</RouterLink>
    </div>
  </div>
</template>
