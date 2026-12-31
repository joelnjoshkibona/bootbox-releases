<script setup lang="ts">
import { backend } from '@/app/backend'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { computed, defineAsyncComponent, nextTick, reactive, ref, type Component } from 'vue'
import { motionShake } from '@/components/app/motion'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useSignIn } from '@/modules/auth/pages/useSignIn'
import SignInMethods from '@/modules/auth/pages/SignInMethods.vue'
import { ModuleSlot } from '@/components/app/module-slot'
import { modules } from '@/app/modules'
import { signInFields } from '@/app/extensions'

// Sign in (prototype AuthView, login step). The icon follows what is typed: email, phone number or username.
const { t, te } = useI18n()
// the identifier's example is the product's own (brandPanel.json), like the panel's words; a neutral one without it
const example = te('brandPanel.placeholder') ? t('brandPanel.placeholder') : t('auth.login.placeholder')
const router = useRouter()
const auth = useAuthStore()
const { carry, finish } = useSignIn()

// Starts from the hint another step left (Back from Forgot password, an accepted invitation).
const id = ref(auth.identifierHint)
const pw = ref('')
const show = ref(false)
const remember = ref(true) // the app always keeps you signed in: no box to untick
const caps = ref(false)
const busy = ref(false)
const err = ref('')
/* the fields other modules add (extendModule('Auth', { signIn })); a refusal keyed by one shows under it */
const fields = signInFields(modules).map((x) => ({ key: x.key, component: typeof x.component === 'function' && !('setup' in x.component) && !('render' in x.component) ? defineAsyncComponent(x.component as () => Promise<Component>) : (x.component as Component) }))
const extra = reactive<Record<string, string | null>>(Object.fromEntries(fields.map((x) => [x.key, null])))
const fieldErrors = reactive<Record<string, string>>({})

const kind = computed<'email' | 'phone' | 'username'>(() => (id.value.includes('@') ? 'email' : id.value.trim() && /^[+\d][\d\s]*$/.test(id.value.trim()) ? 'phone' : 'username'))
const ICON = { email: 'Mail', phone: 'Phone', username: 'User' } as const

const capsCheck = (e: KeyboardEvent) => (caps.value = !!e.getModifierState?.('CapsLock'))

function failure(e: unknown): string {
  if (!(e instanceof ApiError)) return t('auth.login.failed')
  const data = (e.data ?? {}) as { attempts_left?: number; lockout_minutes?: number }
  const minutes = data.lockout_minutes ?? 15
  if (e.status === 429) return e.message || t('auth.login.locked', { minutes })
  if (e.status === 422 || e.status === 401) {
    if (typeof data.attempts_left === 'number') {
      if (data.attempts_left <= 0) return e.message || t('auth.login.locked', { minutes })
      return t('auth.login.mismatch', { kind: t(`auth.login.kind.${kind.value}`), n: data.attempts_left, minutes }, data.attempts_left)
    }
    return t('auth.login.mismatchNoCount', { kind: t(`auth.login.kind.${kind.value}`) })
  }
  return t('auth.login.failed')
}

function forgot() {
  auth.identifierHint = id.value.trim()
  // a backend whose password recovery lives in its existing app sends users there.
  const elsewhere = backend().forgotPasswordUrl
  if (elsewhere) return window.location.assign(elsewhere)
  void router.push({ name: 'forgot' })
}

/** a refused sign-in focuses the field to fix and shakes it once. */
function refuse(field: 'li-id' | 'li-pw', message: string) {
  err.value = message
  void nextTick(() => {
    const input = document.getElementById(field)
    input?.focus()
    motionShake(input?.closest('.grid'))
  })
}

async function submit() {
  if (busy.value) return
  if (!id.value.trim()) return refuse('li-id', t('auth.login.identifierRequired'))
  if (!pw.value) return refuse('li-pw', t('auth.login.passwordRequired'))
  err.value = ''
  Object.keys(fieldErrors).forEach((k) => delete fieldErrors[k])
  busy.value = true
  auth.identifierHint = id.value.trim()
  try {
    const out = await auth.login(id.value.trim(), pw.value, remember.value, { ...extra })
    if (out.kind === 'step') await router.push({ name: 'twofa', query: carry() })
    else await finish(out.open_org)
  } catch (e) {
    const mine = e instanceof ApiError ? Object.entries(e.errors ?? {}).filter(([k]) => k in extra) : []
    if (mine.length) for (const [k, v] of mine) fieldErrors[k] = Array.isArray(v) ? String(v[0]) : String(v)
    else refuse('li-pw', failure(e))
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <form class="grid gap-5" novalidate @submit.prevent="submit">
    <div><h1 class="text-2xl font-semibold tracking-tight">{{ t('auth.login.title') }}</h1><p class="mt-1 text-sm text-muted-foreground">{{ t('auth.login.subtitle') }}</p></div>
    <div class="grid gap-1.5">
      <label for="li-id" class="text-sm font-medium">{{ t('auth.login.identifier') }}</label>
      <div class="relative"><Icon :name="ICON[kind]" :size="15" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" /><Input id="li-id" v-model="id" class="!h-10 pl-9" autocomplete="username" :placeholder="example" /></div>
    </div>
    <div class="grid gap-1.5">
      <div class="flex items-center justify-between"><label for="li-pw" class="text-sm font-medium">{{ t('auth.login.password') }}</label><button type="button" class="inline-flex min-h-8 items-center text-xs font-medium text-primary underline-offset-4 hover:underline" @click="forgot">{{ t('auth.login.forgot') }}</button></div>
      <div class="relative">
        <Input id="li-pw" v-model="pw" class="!h-10 pr-[4.25rem]" :type="show ? 'text' : 'password'" autocomplete="current-password" @keydown="capsCheck" @keyup="capsCheck" />
        <Icon name="KeyRound" :size="15" class="pointer-events-none absolute right-11 top-1/2 -translate-y-1/2 text-muted-foreground" data-testid="pw-key" />
        <button type="button" class="absolute right-1 top-1/2 grid h-8 w-8 -translate-y-1/2 place-items-center rounded-md text-muted-foreground hover:text-foreground" :aria-label="show ? t('auth.login.hidePassword') : t('auth.login.showPassword')" @click="show = !show"><Icon :name="show ? 'EyeOff' : 'Eye'" :size="16" /></button>
      </div>
      <p v-if="caps" class="flex items-center gap-1.5 text-xs text-warning"><Icon name="ArrowBigUp" :size="13" />{{ t('auth.login.capsLock') }}</p>
    </div>
    <component :is="x.component" v-for="x in fields" :key="x.key" v-model="extra[x.key]" :error="fieldErrors[x.key]" />
    <label class="flex min-h-8 items-center gap-2 text-sm"><Checkbox v-model="remember" />{{ t('auth.login.keepSignedIn') }}</label>
    <p v-if="err" class="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ err }}</p>
    <Button type="submit" class="!h-10" :disabled="busy"><Icon v-if="busy" name="LoaderCircle" class="animate-spin" />{{ busy ? t('auth.login.submitting') : t('auth.login.submit') }}</Button>
    <SignInMethods :disabled="busy" />
    <ModuleSlot name="signIn.below" />
  </form>
</template>
