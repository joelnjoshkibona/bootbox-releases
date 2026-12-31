<script setup lang="ts">
import { webAddress } from '@/app/product'
import { NewOrgDialog, OrgAvatar } from '@/components/app/org-switcher'
import { Skeleton } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Icon } from '@/components/ui/icon'
import { openModal } from '@/app/composables/useModal'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore, type MyOrg } from '@/app/stores/org'
import { onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { usedWhen } from '@/modules/auth/pages/usedWhen'
import { NotSavedYet } from '@/app/lib/held'

// Organization picker (prototype AuthView, orgpick step). Always shown after sign-in unless the user chose to
// open their last organization every time. Picking one tells the server (open_last) and goes to /{slug}.
const { t, te } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const orgs = useOrgStore()

const loading = ref(!orgs.loaded)
const failed = ref(false)
const rememberOrg = ref(true)
const opening = ref<string | null>(null)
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

const meta = (o: MyOrg) => {
  // a product's own main role has no translation: its name shows
  const role = te(`auth.roles.${o.role}`) ? t(`auth.roles.${o.role}`) : (o.role_name ?? o.role)
  const address = webAddress(o.slug)
  const when = usedWhen(o.last_used_at, t)
  return when ? t('auth.orgpick.metaUsed', { role, address, when }) : t('auth.orgpick.meta', { role, address })
}

async function pick(o: MyOrg) {
  if (opening.value) return
  opening.value = o.slug
  err.value = ''
  try {
    await orgs.enter(o.slug, rememberOrg.value)
  } catch (e) {
    if (!(e instanceof NotSavedYet)) err.value = t('auth.orgpick.enterFailed')
    opening.value = null
    return
  }
  const name = (auth.user?.name ?? '').split(' ')[0]
  toast(t('auth.orgpick.welcome', { name }), t(auth.deviceToken() ? 'auth.orgpick.welcomeTrusted' : 'auth.orgpick.welcomeBody', { org: o.name }), 'LogIn')
  await router.push(`/${o.slug}`)
  opening.value = null
}

/* Create organization: only for someone with no organization yet (the prototype's picker has no create row; the
 * switcher keeps it). The same New organization dialog as the switcher; on success enter it like a pick. */
function openNewOrg() {
  const state = reactive({
    submitting: false,
    error: '',
    checkSlug: (s: string) => orgs.slugAvailable(s),
    onCreate: async (input: { name: string; slug: string; accent: string }) => {
      state.submitting = true
      state.error = ''
      try {
        const created = await orgs.create(input)
        handle.close()
        await orgs.enter(created.slug, rememberOrg.value)
        const name = (auth.user?.name ?? '').split(' ')[0]
        toast(t('auth.orgpick.welcome', { name }), t('newOrg.createdBody'), 'Building2')
        await router.push(`/${created.slug}`)
      } catch (e) {
        if (!(e instanceof NotSavedYet)) state.error = e instanceof ApiError && e.status === 422 ? (e.errors.slug?.[0] ?? e.message) : t('newOrg.failed')
      } finally {
        state.submitting = false
      }
    },
  })
  const handle = openModal(NewOrgDialog, state)
}

async function signOut() {
  await auth.logout()
  await router.replace({ name: 'login' })
}
</script>

<template>
  <div class="grid gap-5">
    <div><h1 class="text-2xl font-semibold tracking-tight">{{ t('auth.orgpick.title') }}</h1><p v-if="!loading && !failed && orgs.orgs.length" class="mt-1 text-sm text-muted-foreground">{{ t('auth.orgpick.subtitle', { n: orgs.orgs.length }) }}</p></div>

    <div v-if="loading" class="grid gap-2" role="status" aria-busy="true">
      <div v-for="i in 3" :key="i" class="flex items-center gap-3 rounded-xl border bg-card p-3 shadow-sm"><Skeleton class="h-10 w-10 rounded-md" /><div class="grid flex-1 gap-1.5"><Skeleton class="h-4 w-1/2" /><Skeleton class="h-3 w-3/4" /></div></div>
    </div>

    <div v-else-if="failed" class="grid justify-items-start gap-3 rounded-xl border bg-card p-4 text-sm shadow-sm" role="alert">
      <p class="flex items-center gap-2 text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('auth.orgpick.failed') }}</p>
      <Button variant="outline" size="sm" @click="load"><Icon name="RefreshCw" :size="14" />{{ t('auth.orgpick.retry') }}</Button>
    </div>

    <template v-else>
      <div v-if="!orgs.orgs.length" class="grid justify-items-start gap-3 rounded-xl border bg-card p-4 text-sm shadow-sm">
        <div><p class="font-medium">{{ t('auth.orgpick.none') }}</p><p class="mt-1 text-muted-foreground">{{ t('auth.orgpick.noneHelp') }}</p></div>
        <Button variant="outline" size="sm" @click="signOut"><Icon name="LogOut" :size="14" />{{ t('auth.orgpick.signOut') }}</Button>
      </div>
      <div class="grid grid-cols-[minmax(0,1fr)] gap-2">
        <button v-for="(o, i) in orgs.orgs" :key="o.slug" type="button" :disabled="!!opening" class="kpi group flex items-center gap-3 rounded-xl border bg-card p-3 text-left shadow-sm transition-all hover:-translate-y-0.5 hover:border-primary/50 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-70" :style="{ animationDelay: i * 60 + 'ms' }" @click="pick(o)">
          <OrgAvatar :org="o" size="lg" />
          <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ o.name }}</span><span class="tnum block truncate text-xs text-muted-foreground">{{ meta(o) }}</span></span>
          <Icon :name="opening === o.slug ? 'LoaderCircle' : 'ChevronRight'" :size="16" :class="['text-muted-foreground transition-transform', opening === o.slug ? 'animate-spin' : 'group-hover:translate-x-0.5']" />
        </button>
        <button v-if="!orgs.orgs.length" type="button" :disabled="!!opening" class="group flex min-h-10 items-center gap-3 rounded-xl border border-dashed bg-card p-3 text-left transition-colors hover:border-primary/50 hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-70" @click="openNewOrg">
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-md border border-dashed text-muted-foreground"><Icon name="Plus" :size="16" /></span>
          <span class="min-w-0 flex-1 truncate font-medium">{{ t('orgSwitcher.create') }}</span>
        </button>
      </div>
      <p v-if="err" class="flex items-center gap-1.5 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="14" />{{ err }}</p>
      <label v-if="orgs.orgs.length" class="flex min-h-8 items-center gap-2 text-sm text-muted-foreground"><Checkbox v-model="rememberOrg" />{{ t('auth.orgpick.rememberOrg') }}</label>
    </template>
  </div>
</template>
