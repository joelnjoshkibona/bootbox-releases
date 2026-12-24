<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { motionShake } from '@/components/app/motion'
import { PinInput } from '@/components/app/pin-input'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { safeRedirect } from '@/app/router/guards'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { useTwoStepSetup } from '@/modules/auth/components/useTwoStepSetup'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

/*
 * The step an organization that asks every user to use an authenticator app shows before anything else of it, outside
 * the shell, to a user who signed in with a password and has no app yet (the server refuses the organization's data
 * until then). 1. the QR code and its key, 2. the app's first code and Turn on, then the recovery codes once; I have
 * saved them opens the organization (or the page first asked for). Sign out and Open another organization are the
 * only other ways out.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const orgs = useOrgStore()
const { setup, codes, error, busy, start, confirm, copyCodes, downloadCodes } = useTwoStepSetup()

const slug = computed(() => String(route.params.org))
const orgName = computed(() => orgs.orgs.find((o) => o.slug === slug.value)?.name ?? '')
const code = ref('')
const pin = ref<InstanceType<typeof PinInput> | null>(null)

watch(code, (v) => {
  if (v) error.value = ''
})

onMounted(async () => {
  if (await start()) void nextTick(() => pin.value?.focus(0))
})

async function turnOn(done?: string) {
  const value = done ?? code.value
  if (busy.value || value.length < 6) return
  if (await confirm(value)) return
  // a refused code says so, empties the boxes and shakes them once
  code.value = ''
  void nextTick(() => {
    pin.value?.focus(0)
    motionShake(document.querySelector('[data-pin-input]'))
  })
}

async function copyKey() {
  await navigator.clipboard?.writeText(setup.value?.secret ?? '')
  toast(t('auth.twoStepRequired.keyCopied'), '', 'Copy')
}

function saved() {
  void router.replace(safeRedirect(route.query.redirect) ?? `/${slug.value}`)
}

async function signOut() {
  await auth.logout()
  await router.replace({ name: 'login' })
}
</script>

<template>
  <div class="grid gap-5" data-testid="two-step-required">
    <template v-if="!codes.length">
      <div>
        <span class="grid h-11 w-11 place-items-center rounded-full bg-primary/10 text-primary"><Icon name="ShieldCheck" :size="20" /></span>
        <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ t('auth.twoStepRequired.title') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('auth.twoStepRequired.why', { org: orgName }) }}</p>
      </div>
      <div class="grid gap-3">
        <p class="text-sm"><span class="font-medium">1.</span> {{ t('auth.twoStepRequired.step1') }}</p>
        <div v-if="setup" class="flex items-center gap-4">
          <img :src="setup.qr_svg" :alt="t('auth.twoStep.qrAlt')" width="132" height="132" class="h-[132px] w-[132px] shrink-0 rounded-md border bg-white p-1" />
          <div class="grid min-w-0 gap-1.5 text-sm">
            <span class="text-muted-foreground">{{ t('auth.twoStepRequired.manual') }}</span>
            <code class="break-all font-mono text-sm font-semibold tracking-wider" :aria-label="t('auth.twoStepRequired.key')" data-testid="setup-key">{{ setup.secret?.match(/.{1,4}/g)?.join(' ') }}</code>
            <Button type="button" variant="outline" size="sm" class="justify-self-start" @click="copyKey"><Icon name="Copy" :size="14" />{{ t('auth.twoStepRequired.copy') }}</Button>
          </div>
        </div>
        <div v-else-if="busy" class="h-[132px] w-[132px] animate-pulse rounded-md border bg-muted" role="status" aria-busy="true"></div>
        <div v-else class="flex flex-wrap items-center gap-3 text-sm" role="alert">
          <span class="flex items-center gap-1.5 text-destructive"><Icon name="CircleAlert" :size="14" />{{ error || t('auth.twoStepRequired.startFailed') }}</span>
          <Button type="button" variant="outline" size="sm" @click="start">{{ t('auth.twoStepRequired.retry') }}</Button>
        </div>
      </div>
      <form v-if="setup" class="grid gap-3" novalidate @submit.prevent="turnOn()">
        <p class="text-sm"><span class="font-medium">2.</span> {{ t('auth.twoStepRequired.step2') }}</p>
        <PinInput ref="pin" v-model="code" :length="6" spread :invalid="!!error" :disabled="busy" @complete="turnOn" />
        <p v-if="error" class="flex items-center gap-1.5 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="14" />{{ error }}</p>
        <Button type="submit" class="!h-10" :disabled="busy"><Icon v-if="busy" name="LoaderCircle" class="animate-spin" />{{ busy ? t('auth.twoStepRequired.checking') : t('auth.twoStepRequired.turnOn') }}</Button>
      </form>
    </template>

    <template v-else>
      <div>
        <span class="grid h-11 w-11 place-items-center rounded-full bg-success/15 text-success"><Icon name="KeyRound" :size="20" /></span>
        <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ t('auth.twoStep.codesTitle') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('auth.twoStep.codesHint') }}</p>
      </div>
      <ul class="grid grid-cols-2 gap-1.5 rounded-md border bg-muted/50 p-3 font-mono text-sm font-semibold tabular-nums" data-testid="recovery-codes">
        <li v-for="c in codes" :key="c" class="text-center">{{ c }}</li>
      </ul>
      <div class="grid grid-cols-2 gap-2">
        <Button type="button" variant="outline" @click="copyCodes"><Icon name="Copy" :size="14" />{{ t('auth.twoStep.copy') }}</Button>
        <Button type="button" variant="outline" @click="downloadCodes"><Icon name="Download" :size="14" />{{ t('auth.twoStepRequired.download') }}</Button>
      </div>
      <Button type="button" class="!h-10" @click="saved">{{ t('auth.twoStep.saved') }}</Button>
    </template>

    <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-4 text-sm">
      <button type="button" class="inline-flex min-h-8 items-center text-muted-foreground hover:text-foreground" @click="signOut"><Icon name="LogOut" :size="14" class="mr-1" />{{ t('auth.twoStepRequired.signOut') }}</button>
      <RouterLink v-if="orgs.orgs.length > 1" :to="{ name: 'orgs' }" class="inline-flex min-h-8 items-center font-medium text-primary underline-offset-4 hover:underline">{{ t('auth.twoStepRequired.otherOrg') }}</RouterLink>
    </div>
  </div>
</template>
