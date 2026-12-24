<script setup lang="ts">
import { backend } from '@/app/backend'
import type { SignInMethod } from '@/app/backend/types'
import { safeRedirect } from '@/app/router/guards'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

/*
 * The other ways to sign in the server offers the phone (Google first), under the sign-in form. The server offers
 * none until it knows the app's deep link (PHONE_SIGN_IN_SCHEME), and none shows then. A tap opens the system's
 * sign-in browser; the provider comes back to the app at /login/<method> (SignInMethod.vue).
 */
const props = defineProps<{ disabled?: boolean }>()
const { t } = useI18n()
const route = useRoute()
const methods = ref<SignInMethod[]>([])
const failed = ref(false)

onMounted(async () => {
  try {
    methods.value = (await backend().signInMethods?.()) ?? []
  } catch {
    methods.value = [] // the password form still works
  }
})

async function go(m: SignInMethod) {
  failed.value = false
  try {
    await backend().startSignIn?.(m.key, safeRedirect(route.query.redirect) ?? null)
  } catch {
    failed.value = true
  }
}
</script>

<template>
  <template v-if="methods.length">
    <div class="flex items-center gap-3 text-xs text-muted-foreground"><span class="h-px flex-1 bg-border" />{{ t('auth.methods.or') }}<span class="h-px flex-1 bg-border" /></div>
    <button v-for="m in methods" :key="m.key" type="button" class="press inline-flex h-10 w-full items-center justify-center gap-2 rounded-md border bg-card text-sm font-medium shadow-sm disabled:opacity-60" :disabled="props.disabled" :data-method="m.key" @click="go(m)">
      <svg v-if="m.key === 'google'" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="#4285F4" d="M22.6 12.3c0-.8-.1-1.5-.2-2.3H12v4.3h6c-.3 1.4-1 2.5-2.2 3.3v2.8h3.6c2.1-1.9 3.2-4.8 3.2-8.1z" /><path fill="#34A853" d="M12 23c3 0 5.5-1 7.4-2.7l-3.6-2.8c-1 .7-2.3 1.1-3.8 1.1-2.9 0-5.4-2-6.3-4.6H2v2.9C3.8 20.5 7.6 23 12 23z" /><path fill="#FBBC05" d="M5.7 14c-.2-.7-.4-1.4-.4-2s.1-1.4.4-2V7.1H2C1.4 8.6 1 10.2 1 12s.4 3.4 1 4.9L5.7 14z" /><path fill="#EA4335" d="M12 5.4c1.6 0 3.1.6 4.3 1.7l3.2-3.2C17.5 2 15 1 12 1 7.6 1 3.8 3.5 2 7.1L5.7 10c.9-2.6 3.4-4.6 6.3-4.6z" /></svg>
      {{ m.key === 'google' ? t('auth.methods.google') : m.label }}
    </button>
    <p v-if="failed" class="text-sm text-destructive" role="alert">{{ t('auth.methods.failed') }}</p>
  </template>
</template>
