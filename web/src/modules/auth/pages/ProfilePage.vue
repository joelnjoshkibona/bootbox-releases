<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import SignInDetails from '@/modules/auth/components/SignInDetails.vue'
import TrustedDevicesCard from '@/modules/auth/components/TrustedDevicesCard.vue'
import TwoStepCard from '@/modules/auth/components/TwoStepCard.vue'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { ApiError, api } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

/*
 * Profile (the avatar menu): the signed-in user's name, how they sign in (each changed through its own step, see
 * SignInDetails), their password, two-step verification and trusted devices (the avatar menu's own items scroll to
 * those two).
 */
const { t } = useI18n()
const auth = useAuthStore()
usePageTitle(() => t('auth.profile.title'))

const name = ref(auth.user?.name ?? '')
watch(() => auth.user?.name, (v) => (name.value = v ?? ''))
const nameError = ref('')
const savingName = ref(false)
const nameChanged = computed(() => name.value.trim() !== '' && name.value.trim() !== (auth.user?.name ?? ''))

async function saveName() {
  nameError.value = ''
  savingName.value = true
  try {
    await api('/profile/update', { method: 'PUT', body: { name: name.value.trim() } })
    await auth.loadProfile()
    toast(t('auth.profile.nameSaved'), '', 'CircleCheck')
  } catch (e) {
    nameError.value = e instanceof ApiError ? (e.errors.name?.[0] ?? e.message) : t('auth.profile.failed')
  } finally {
    savingName.value = false
  }
}

const minLength = computed(() => (typeof auth.user?.password_min_length === 'number' ? auth.user.password_min_length : 8))
const pw = reactive({ current_password: '', password: '', password_confirmation: '' })
const pwErrors = ref<Record<string, string>>({})
const savingPw = ref(false)
const pwReady = computed(() => !!pw.current_password && !!pw.password && !!pw.password_confirmation)

async function changePassword() {
  pwErrors.value = {}
  savingPw.value = true
  try {
    await api('/profile/password', { method: 'PUT', body: { ...pw } })
    Object.assign(pw, { current_password: '', password: '', password_confirmation: '' })
    toast(t('auth.profile.passwordChanged'), '', 'CircleCheck')
  } catch (e) {
    pwErrors.value = e instanceof ApiError ? Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0] ?? ''])) : {}
    if (!Object.keys(pwErrors.value).length) pwErrors.value = { form: e instanceof ApiError ? e.message : t('auth.profile.failed') }
  } finally {
    savingPw.value = false
  }
}

// The avatar menu's Two-step verification and Trusted devices open Profile at their section.
const route = useRoute()
async function scrollToSection() {
  await nextTick()
  if (route.hash) document.getElementById(route.hash.slice(1))?.scrollIntoView({ block: 'start' })
}
onMounted(scrollToSection)
watch(() => route.hash, scrollToSection)

</script>

<template>
  <div class="page-narrow grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="profile">
    <div>
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('auth.profile.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('auth.profile.subtitle') }}</p>
    </div>

    <Card class="grid gap-4 p-4 sm:p-5">
      <form class="grid gap-1.5" @submit.prevent="saveName">
        <label for="profile-name" class="text-sm font-medium">{{ t('auth.profile.name') }}</label>
        <div class="flex flex-wrap gap-2">
          <Input id="profile-name" v-model="name" class="min-w-0 flex-1" autocomplete="name" :aria-invalid="!!nameError" />
          <Button type="submit" :disabled="!nameChanged || savingName">{{ t('auth.profile.save') }}</Button>
        </div>
        <p v-if="nameError" class="text-xs text-destructive">{{ nameError }}</p>
      </form>
      <SignInDetails />
    </Card>

    <Card class="p-4 sm:p-5">
      <form class="grid gap-3" @submit.prevent="changePassword">
        <div>
          <h3 class="font-semibold">{{ t('auth.profile.password') }}</h3>
          <p class="text-xs text-muted-foreground">{{ t('auth.profile.passwordHint', { n: minLength }) }}</p>
        </div>
        <Field v-for="f in (['current_password', 'password', 'password_confirmation'] as const)" :id="`profile-${f}`" :key="f" :label="t(`auth.profile.fields.${f}`)" :error="pwErrors[f]">
          <Input v-model="pw[f]" type="password" :autocomplete="f === 'current_password' ? 'current-password' : 'new-password'" />
        </Field>
        <p v-if="pwErrors.form" class="text-xs text-destructive">{{ pwErrors.form }}</p>
        <div><Button type="submit" :disabled="!pwReady || savingPw">{{ t('auth.profile.changePassword') }}</Button></div>
      </form>
    </Card>

    <TwoStepCard />
    <TrustedDevicesCard />
  </div>
</template>
