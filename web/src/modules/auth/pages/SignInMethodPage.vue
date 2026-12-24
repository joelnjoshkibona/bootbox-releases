<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { useAuthStore } from '@/app/stores/auth'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useSignIn } from '@/modules/auth/pages/useSignIn'

// Back from a sign-in method's provider (Google). The address fragment carries a one-time code, swapped here for the
// session (complete by itself: no second step), or why it was refused.
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { carry, finish } = useSignIn()

const error = ref<'' | 'not_invited' | 'unverified' | 'failed'>('')
const email = ref('')

onMounted(async () => {
  const fragment = new URLSearchParams(window.location.hash.replace(/^#/, ''))
  // the code is used once: it leaves the address before anything else happens
  window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search)
  const code = fragment.get('code')
  const refused = fragment.get('error')
  if (code) {
    try {
      return await finish(await auth.signInWith(String(route.params.method), code))
    } catch {
      error.value = 'failed'
      return
    }
  }
  error.value = refused === 'not_invited' || refused === 'unverified' ? refused : 'failed'
  email.value = fragment.get('email') ?? ''
})

const back = () => router.replace({ name: 'login', query: carry() })
</script>

<template>
  <div class="grid gap-5">
    <div v-if="!error" class="flex items-center gap-2 text-sm text-muted-foreground" role="status"><Icon name="LoaderCircle" class="animate-spin" />{{ t('auth.methods.signingIn') }}</div>
    <template v-else>
      <div>
        <span class="grid h-11 w-11 place-items-center rounded-full bg-destructive/10 text-destructive"><Icon name="CircleAlert" :size="20" /></span>
        <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ t('auth.methods.refusedTitle') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground" role="alert">{{ t(`auth.methods.${error}`, { email }) }}</p>
      </div>
      <Button class="!h-10" @click="back">{{ t('auth.methods.back') }}</Button>
    </template>
  </div>
</template>
