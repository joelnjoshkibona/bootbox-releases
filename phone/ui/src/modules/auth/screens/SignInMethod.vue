<script setup lang="ts">
import { useAuthStore } from '@/app/stores/auth'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import AuthShell from './AuthShell.vue'
import { useSignIn } from '@/modules/auth/pages/useSignIn'

/*
 * Back from a sign-in method's provider (Google), on the app's deep link: the API sent the browser to
 * <scheme>://login/<method>?code=…, which the app opens here. The one-time code is swapped for the session (complete by
 * itself: no second step), or the screen says why the sign-in was refused.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { carry, finish } = useSignIn()

const error = ref<'' | 'not_invited' | 'unverified' | 'failed'>('')
const email = ref('')

onMounted(async () => {
  const code = typeof route.query.code === 'string' ? route.query.code : ''
  const refused = typeof route.query.error === 'string' ? route.query.error : ''
  email.value = typeof route.query.email === 'string' ? route.query.email : ''
  // the code is used once: it leaves the address before anything else happens
  await router.replace({ query: carry() })
  if (code) {
    try {
      return await finish(await auth.signInWith(String(route.params.method), code))
    } catch {
      error.value = 'failed'
      return
    }
  }
  error.value = refused === 'not_invited' || refused === 'unverified' ? refused : 'failed'
})
</script>

<template>
  <AuthShell :title="t('auth.brand.name')">
    <p v-if="!error" class="flex items-center justify-center gap-2 text-sm text-muted-foreground" role="status"><Icon name="LoaderCircle" class="animate-spin" />{{ t('auth.methods.signingIn') }}</p>
    <div v-else class="grid gap-4 text-center" data-testid="sign-in-refused">
      <h2 class="text-base font-semibold">{{ t('auth.methods.refusedTitle') }}</h2>
      <p class="text-sm text-muted-foreground" role="alert">{{ t(`auth.methods.${error}`, { email }) }}</p>
      <Btn @click="router.replace({ name: 'login', query: carry() })">{{ t('auth.methods.back') }}</Btn>
    </div>
  </AuthShell>
</template>
