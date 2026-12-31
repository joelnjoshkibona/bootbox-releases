<script setup lang="ts">
import { webAddress } from '@/app/product'
import { safeRedirect } from '@/app/router/guards'
import { signOutOfThisPhone } from '@/app/lib/signOut'
import { useOrgStore, type MyOrg } from '@/app/stores/org'
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import OtpBoxes from '@/components/ui/OtpBoxes.vue'
import Sheet from '@/components/ui/Sheet.vue'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import RecoveryCodes from '../components/RecoveryCodes.vue'
import SetupKey from '../components/SetupKey.vue'
import { useTwoStepSetup } from '../pages/useTwoStepSetup'
import AuthShell from './AuthShell.vue'
import { NotSavedYet } from '@/app/lib/held'

/**
 * The organization requires an authenticator app and this user, signed in with a password, has none: this full screen
 * comes before anything else of it (phone kit TwoStepRequired), with the sign-in screens' colored top and no bottom bar
 * or menu. The key with Copy and Open in authenticator app, the app's code, then the recovery codes; I have saved them
 * goes on into the organization. Only Sign out and Open another organization lead away. The server refuses the
 * organization's data until it is done, and the router brings this screen whatever asked.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const orgs = useOrgStore()
const { step, setup, code, codes, error, busy, start, turnOn } = useTwoStepSetup()
const choosing = ref(false)
const opening = ref<string | null>(null)
const leaving = ref(false)

const slug = computed(() => String(route.params.org))
const org = computed(() => orgs.current?.name ?? '')
const others = computed(() => orgs.orgs.length > 1)
const head = computed(() => step.value === 'code'
  ? [t('account.required.codeTitle'), t('account.required.codeSub', { org: org.value })]
  : step.value === 'codes'
    ? [t('account.required.codesTitle'), t('account.required.codesSub')]
    : [t('account.required.title'), t('account.required.sub', { org: org.value })])

onMounted(start)

/** The codes are kept: on into the organization, to the page that was asked for. */
async function saved() {
  codes.value = []
  toast(t('account.required.done'), '', 'ShieldCheck')
  const redirect = safeRedirect(route.query.redirect)
  await router.replace(redirect?.startsWith(`/${slug.value}`) ? redirect : `/${slug.value}`)
}

async function signOut() {
  if (leaving.value) return
  leaving.value = true
  try {
    await signOutOfThisPhone(router)
  } finally {
    leaving.value = false
  }
}

async function open(o: MyOrg) {
  if (opening.value) return
  if (o.slug === slug.value) return void (choosing.value = false)
  opening.value = o.slug
  try {
    await orgs.enter(o.slug)
    choosing.value = false
    await router.replace(`/${o.slug}`)
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('account.required.openFailed'), '', 'CircleAlert')
  } finally {
    opening.value = null
  }
}
const STEP = 'text-[11px] font-semibold uppercase tracking-wider text-muted-foreground'
</script>

<template>
  <div class="relative flex min-h-0 flex-1 flex-col" data-testid="tworeq">
    <AuthShell :title="head[0]" :sub="head[1]">
      <div v-if="step === 'key' && setup" data-testid="tworeq-key">
        <p :class="STEP">{{ t('account.twoStep.step1') }}</p>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('account.twoStep.keyText') }}</p>
        <SetupKey :setup="setup" />
        <Btn full class="mt-4" @click="step = 'code'">{{ t('account.twoStep.next') }}</Btn>
      </div>

      <div v-else-if="step === 'code'" data-testid="tworeq-code">
        <p :class="STEP">{{ t('account.twoStep.step2') }}</p>
        <p class="mb-4 mt-1 text-sm text-muted-foreground">{{ t('account.twoStep.codeText') }}</p>
        <OtpBoxes v-model="code" :label="t('account.twoStep.codeLabel')" @done="turnOn" />
        <ErrorLine :show="!!error" class="mt-2 text-center">{{ error }}</ErrorLine>
        <div class="mt-4 grid grid-cols-2 gap-2"><Btn v="outline" @click="step = 'key'">{{ t('account.twoStep.back') }}</Btn><Btn :disabled="code.length !== 6 || busy" @click="turnOn">{{ busy ? t('account.twoStep.checking') : t('account.twoStep.turnOn') }}</Btn></div>
      </div>

      <div v-else-if="step === 'codes'" data-testid="tworeq-codes">
        <p class="text-sm text-muted-foreground">{{ t('account.required.codesText') }}</p>
        <RecoveryCodes :codes="codes" />
        <Btn full class="mt-2" @click="saved">{{ t('account.twoStep.saved') }}</Btn>
      </div>

      <div v-else class="grid justify-items-center gap-3 py-4 text-center">
        <Icon v-if="busy" name="LoaderCircle" :size="22" class="animate-spin text-muted-foreground" />
        <template v-else-if="error"><ErrorLine show>{{ error }}</ErrorLine><Btn v="outline" @click="start">{{ t('auth.orgpick.retry') }}</Btn></template>
      </div>

      <div class="mt-6 flex items-center justify-between gap-2 border-t pt-4 text-sm">
        <button type="button" class="press inline-flex h-9 items-center gap-1.5 font-medium text-muted-foreground" :disabled="leaving" data-testid="tworeq-signout" @click="signOut"><Icon name="LogOut" :size="16" />{{ t('account.required.signOut') }}</button>
        <button v-if="others" type="button" class="press inline-flex h-9 items-center gap-1.5 font-medium text-primary" data-testid="tworeq-other" @click="choosing = true"><Icon name="ArrowLeftRight" :size="16" />{{ t('account.required.other') }}</button>
      </div>
    </AuthShell>

    <Sheet :open="choosing" :title="t('account.required.other')" :sub="t('account.required.otherSub')" @close="choosing = false">
      <div class="divide-y px-1 pb-2">
        <button v-for="o in orgs.orgs" :key="o.uuid" type="button" :disabled="!!opening" class="press flex w-full items-center gap-3 px-4 py-3 text-left disabled:opacity-60" :data-org="o.slug" @click="open(o)">
          <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-muted text-sm font-bold text-muted-foreground">{{ o.initial }}</span>
          <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ o.name }}</span><span class="block break-words text-xs text-muted-foreground">{{ o.slug === slug ? t('account.required.here') : webAddress(o.slug) }}</span></span>
          <Icon v-if="o.slug === slug" name="Check" :size="16" class="text-primary" />
          <Icon v-else :name="opening === o.slug ? 'LoaderCircle' : 'ChevronRight'" :size="16" :class="opening === o.slug ? 'animate-spin' : 'text-muted-foreground/60'" />
        </button>
      </div>
    </Sheet>
  </div>
</template>
