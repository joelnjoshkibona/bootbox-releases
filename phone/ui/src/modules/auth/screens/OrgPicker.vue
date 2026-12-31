<script setup lang="ts">
import { webAddress } from '@/app/product'
import { Icon } from '@/components/ui/icon'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore, type MyOrg } from '@/app/stores/org'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import Btn from '@/components/ui/Btn.vue'
import AuthShell from './AuthShell.vue'
import { NotSavedYet } from '@/app/lib/held'

/** Which organization (phone kit OrgPicker): shown after sign-in unless they chose to open the last one every time. */
const { t, te } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const orgs = useOrgStore()
const loading = ref(!orgs.loaded)
const failed = ref(false)
const opening = ref<string | null>(null)
const remember = ref(true)
const err = ref('')

async function load() {
  loading.value = true
  failed.value = false
  try {
    await orgs.fetchMine(true)
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
onMounted(load)

async function pick(o: MyOrg) {
  if (opening.value) return
  opening.value = o.slug
  err.value = ''
  try {
    await orgs.enter(o.slug, remember.value)
    await router.replace(`/${o.slug}`)
  } catch (e) {
    if (!(e instanceof NotSavedYet)) err.value = t('auth.orgpick.enterFailed')
    opening.value = null
  }
}
async function signOut() {
  await auth.logout()
  orgs.clear()
  await router.replace('/login')
}
</script>

<template>
  <AuthShell :title="t('auth.orgpick.title')" :sub="t('auth.orgpick.subtitle', { n: orgs.orgs.length })">
    <div v-if="failed" class="grid justify-items-center gap-3 text-center" role="alert"><p class="text-sm text-destructive">{{ t('auth.orgpick.failed') }}</p><Btn v="outline" @click="load">{{ t('auth.orgpick.retry') }}</Btn></div>
    <p v-else-if="!loading && !orgs.orgs.length" class="text-center text-sm text-muted-foreground">{{ t('auth.orgpick.none') }}<br />{{ t('auth.orgpick.noneHelp') }}</p>
    <div v-else class="grid gap-2">
      <button v-for="o in orgs.orgs" :key="o.uuid" type="button" :disabled="!!opening" class="press flex w-full items-center gap-3 rounded-xl border bg-card px-3.5 py-3 text-left disabled:opacity-60" @click="pick(o)">
        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-primary text-sm font-bold text-primary-foreground">{{ o.initial }}</span>
        <span class="min-w-0 flex-1"><span class="block break-words text-sm font-semibold">{{ o.name }}</span><span class="block break-words text-xs text-muted-foreground">{{ te(`auth.roles.${o.role}`) ? t(`auth.roles.${o.role}`) : (o.role_name ?? o.role) }} · {{ webAddress(o.slug) }}</span></span>
        <Icon :name="opening === o.slug ? 'LoaderCircle' : 'ChevronRight'" :size="18" :class="opening === o.slug ? 'animate-spin' : 'text-muted-foreground'" />
      </button>
      <label class="mt-2 flex items-center gap-2 text-sm text-muted-foreground"><input v-model="remember" type="checkbox" class="h-4 w-4 rounded border-input" />{{ t('auth.orgpick.rememberOrg') }}</label>
      <p v-if="err" class="text-sm text-destructive" role="alert">{{ err }}</p>
    </div>
    <button type="button" class="mt-6 w-full text-center text-xs text-muted-foreground" @click="signOut">{{ t('auth.orgpick.signOut') }}</button>
  </AuthShell>
</template>
