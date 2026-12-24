<script setup lang="ts">
import { orgPath } from '@/app/lib/nav'
import { backend } from '@/app/backend'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Header from '@/components/ui/Header.vue'
import OtpBoxes from '@/components/ui/OtpBoxes.vue'
import Pill from '@/components/ui/Pill.vue'
import SettingsRow from '@/components/ui/SettingsRow.vue'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import RecoveryCodes from '../components/RecoveryCodes.vue'
import SetupKey from '../components/SetupKey.vue'
import { useTwoStepSetup } from '../pages/useTwoStepSetup'
import PasswordAskSheet from './PasswordAskSheet.vue'

/**
 * Profile › Two-step verification (prototype TwoStepPage). Two-step is always on: a code by email, or an authenticator
 * app once one is set up. The app is set up on this same phone, which cannot scan its own screen: the setup key with
 * Copy, and Open in authenticator app (the otpauth:// link the server gives, opened by the system's link opener); a QR
 * only when asked, for another device. Then the app's first code turns it on and the recovery codes show once, with
 * Copy and Share. While the app is used: New recovery codes and Stop using the app, each after the password; Stop is
 * not offered while the organization requires the app (its setting, read with the profile).
 * POST /profile/two-factor, /confirm, /recovery-codes, /disable.
 */
const { t } = useI18n()
const auth = useAuthStore()
const orgs = useOrgStore()
const product = computed(() => t('shell.brand'))

const { step, setup, code, codes, error, busy, start, turnOn } = useTwoStepSetup()
const asking = ref<'' | 'codes' | 'stop'>('')

const account = () => backend().account!

function saved() {
  codes.value = []
  step.value = ''
  toast(t('account.twoStep.nowApp'), '', 'ShieldCheck')
}

async function makeCodes(password: string) {
  codes.value = await account().newRecoveryCodes(password)
  step.value = 'codes'
}
async function stop(password: string) {
  await account().disableTwoFactor(password)
  await auth.loadProfile().catch(() => undefined)
  toast(t('account.twoStep.stopped'), '', 'ShieldOff')
}
const ask = computed(() => asking.value === 'stop'
  ? { title: t('account.twoStep.stopTitle'), text: t('account.twoStep.stopText'), action: t('account.twoStep.stop'), tone: 'destructive' as const, run: stop }
  : { title: t('account.twoStep.newCodes'), text: t('account.twoStep.newCodesText'), action: t('account.twoStep.newCodesAction'), tone: 'primary' as const, run: makeCodes })
const STEP = 'text-[11px] font-semibold uppercase tracking-wider text-muted-foreground'
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('account.twoStep.title')" pushed hide-search :parent="orgPath('/profile')" />
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-3 p-3 pb-8" data-testid="twostep">
        <section class="flex items-start gap-3 rounded-xl border bg-card p-4">
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-success/15 text-success"><Icon name="ShieldCheck" :size="20" /></span>
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2"><p class="font-semibold">{{ t('account.twoStep.on') }}</p><Pill tone="success" data-testid="twostep-how">{{ auth.twoFactorOn ? t('account.how.app') : t('account.how.email') }}</Pill></div>
            <p class="mt-1 text-sm text-muted-foreground">{{ auth.twoFactorOn ? t('account.twoStep.appText') : t('account.twoStep.emailText') }}</p>
          </div>
        </section>

        <section v-if="step === 'key' && setup" class="rounded-xl border bg-card p-4" data-testid="twostep-key">
          <p :class="STEP">{{ t('account.twoStep.step1') }}</p>
          <p class="mt-1 font-semibold">{{ t('account.twoStep.keyTitle', { product }) }}</p>
          <p class="mt-1 text-sm text-muted-foreground">{{ t('account.twoStep.keyText') }}</p>
          <SetupKey :setup="setup" />
          <div class="mt-4 grid grid-cols-2 gap-2"><Btn v="outline" @click="step = ''">{{ t('account.twoStep.cancel') }}</Btn><Btn @click="step = 'code'">{{ t('account.twoStep.next') }}</Btn></div>
        </section>

        <section v-else-if="step === 'code'" class="rounded-xl border bg-card p-4" data-testid="twostep-code">
          <p :class="STEP">{{ t('account.twoStep.step2') }}</p>
          <p class="mt-1 font-semibold">{{ t('account.twoStep.codeTitle') }}</p>
          <p class="mb-4 mt-1 text-sm text-muted-foreground">{{ t('account.twoStep.codeText') }}</p>
          <OtpBoxes v-model="code" :label="t('account.twoStep.codeLabel')" @done="turnOn" />
          <ErrorLine :show="!!error" class="mt-2 text-center">{{ error }}</ErrorLine>
          <div class="mt-4 grid grid-cols-2 gap-2"><Btn v="outline" @click="step = 'key'">{{ t('account.twoStep.back') }}</Btn><Btn :disabled="code.length !== 6 || busy" @click="turnOn">{{ busy ? t('account.twoStep.checking') : t('account.twoStep.turnOn') }}</Btn></div>
        </section>

        <section v-else-if="step === 'codes'" class="rounded-xl border bg-card p-4" data-testid="twostep-codes">
          <p class="font-semibold">{{ t('account.twoStep.codesTitle') }}</p>
          <p class="mt-1 text-sm text-muted-foreground">{{ t('account.twoStep.codesText') }}</p>
          <RecoveryCodes :codes="codes" />
          <Btn full class="mt-2" @click="saved">{{ t('account.twoStep.saved') }}</Btn>
        </section>

        <template v-else>
          <template v-if="!auth.twoFactorOn">
            <Btn full :disabled="busy" data-testid="use-app" @click="start"><Icon name="Smartphone" :size="16" />{{ busy ? t('account.twoStep.starting') : t('account.twoStep.useApp') }}</Btn>
            <ErrorLine :show="!!error">{{ error }}</ErrorLine>
          </template>
          <div v-else class="divide-y overflow-hidden rounded-xl border bg-card">
            <SettingsRow icon="KeyRound" :title="t('account.twoStep.newCodes')" :sub="t('account.twoStep.newCodesSub')" data-testid="new-codes" @click="asking = 'codes'" />
            <SettingsRow v-if="!auth.twoFactorRequired" icon="ShieldOff" :title="t('account.twoStep.stop')" :sub="t('account.twoStep.stopSub')" danger data-testid="stop-app" @click="asking = 'stop'" />
          </div>
          <p v-if="auth.twoFactorOn && auth.twoFactorRequired" class="flex items-start gap-2 rounded-xl border bg-muted/40 px-4 py-3 text-sm text-muted-foreground" data-testid="twostep-required"><Icon name="Lock" :size="16" class="mt-0.5 shrink-0" /><span>{{ t('account.twoStep.required', { org: orgs.current?.name ?? '' }) }}</span></p>
        </template>
      </div>
    </div>
    <PasswordAskSheet :open="!!asking" :title="ask.title" :text="ask.text" :action="ask.action" :tone="ask.tone" :run="ask.run" @close="asking = ''" />
  </div>
</template>
