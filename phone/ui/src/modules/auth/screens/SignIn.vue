<script setup lang="ts">
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { backend, has } from '@/app/backend'
import { useSignIn } from '@/modules/auth/pages/useSignIn'
import SignInMethods from '@/modules/auth/components/SignInMethods.vue'
import { computed, defineAsyncComponent, reactive, ref, type Component } from 'vue'
import { modules } from '@/app/modules'
import { signInFields } from '@/app/extensions'
import { ModuleSlot } from '@/components/app/module-slot'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { Icon } from '@/components/ui/icon'
import AuthShell from './AuthShell.vue'

/**
 * Sign in (phone kit SignIn): email, phone or username and the password. The website's rules: five tries then a lock,
 * and the second step when the account has one. The app always keeps you signed in.
 */
const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const { carry, finish } = useSignIn()
const id = ref(auth.identifierHint)
const pw = ref('')
const show = ref(false)
const busy = ref(false)
const err = ref('')
const kind = computed<'email' | 'phone' | 'username'>(() => (id.value.includes('@') ? 'email' : id.value.trim() && /^[+\d][\d\s]*$/.test(id.value.trim()) ? 'phone' : 'username'))
const field = 'flex h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-sm outline-none focus-visible:ring-1 focus-visible:ring-ring'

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

/* the fields other modules add (extendModule('Auth', { signIn })); a refusal keyed by one shows under it */
const fields = signInFields(modules).map((x) => ({ key: x.key, component: typeof x.component === 'function' && !('setup' in x.component) && !('render' in x.component) ? defineAsyncComponent(x.component as () => Promise<Component>) : (x.component as Component) }))
const extra = reactive<Record<string, string | null>>(Object.fromEntries(fields.map((x) => [x.key, null])))
const fieldErrors = reactive<Record<string, string>>({})

async function submit() {
  if (busy.value) return
  if (!id.value.trim()) return void (err.value = t('auth.login.identifierRequired'))
  if (!pw.value) return void (err.value = t('auth.login.passwordRequired'))
  err.value = ''
  Object.keys(fieldErrors).forEach((k) => delete fieldErrors[k])
  busy.value = true
  auth.identifierHint = id.value.trim()
  try {
    const out = await auth.login(id.value.trim(), pw.value, true, { ...extra })
    if (out.kind === 'step') await router.push({ name: 'twofa', query: carry() })
    else await finish(out.open_org)
  } catch (e) {
    const mine = e instanceof ApiError ? Object.entries(e.errors ?? {}).filter(([k]) => k in extra) : []
    if (mine.length) for (const [k, v] of mine) fieldErrors[k] = Array.isArray(v) ? String(v[0]) : String(v)
    else err.value = failure(e)
  } finally {
    busy.value = false
  }
}
const forgotUrl = backend().forgotPasswordUrl ?? null
const canForgot = has('forgotPassword')
</script>

<template>
  <AuthShell :title="t('auth.brand.name')" :sub="t('auth.brand.headline')">
    <form class="grid gap-4" novalidate @submit.prevent="submit">
      <label class="grid gap-1.5 text-sm font-medium">{{ t('auth.login.identifier') }}<input v-model="id" type="text" autocomplete="username" autocapitalize="none" :class="field" /></label>
      <label class="grid gap-1.5 text-sm font-medium">{{ t('auth.login.password') }}
        <span class="relative block"><input v-model="pw" :type="show ? 'text' : 'password'" autocomplete="current-password" :class="field + ' pr-10'" />
          <button type="button" class="press absolute right-1 top-1/2 grid h-7 w-8 -translate-y-1/2 place-items-center text-muted-foreground" :aria-label="show ? t('auth.login.hidePassword') : t('auth.login.showPassword')" @click="show = !show"><Icon :name="show ? 'EyeOff' : 'Eye'" :size="16" /></button></span>
      </label>
      <component :is="x.component" v-for="x in fields" :key="x.key" v-model="extra[x.key]" :error="fieldErrors[x.key]" />
      <p v-if="err" class="text-sm text-destructive" role="alert">{{ err }}</p>
      <!-- hidden when the backend has no reset; a reset that lives in another app opens there -->
      <a v-if="forgotUrl" :href="forgotUrl" class="justify-self-end text-sm font-medium text-primary">{{ t('auth.login.forgot') }}</a>
      <button v-else-if="canForgot" type="button" class="justify-self-end text-sm font-medium text-primary" @click="router.push('/login/forgot')">{{ t('auth.login.forgot') }}</button>
      <button type="submit" :disabled="busy" class="press inline-flex h-9 w-full items-center justify-center rounded-md bg-primary text-sm font-medium text-primary-foreground shadow-sm disabled:opacity-60">{{ busy ? t('auth.login.submitting') : t('auth.login.submit') }}</button>
      <SignInMethods :disabled="busy" />
      <ModuleSlot name="signIn.below" />
    </form>
  </AuthShell>
</template>
