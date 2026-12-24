<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { accountSecurityApi } from '@/app/lib/accountSecurityApi'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { useTwoStepSetup } from '@/modules/auth/components/useTwoStepSetup'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * Two-step verification on Profile. Sign-in always has a second step: a code sent by email, or, once the user sets one
 * up, the code from an authenticator app. Setting up shows a QR code and asks for the app's first code, then shows the
 * recovery codes once. New recovery codes and turning the app off ask for the password again. While the organization
 * asks every user to use the app, there is no way to stop it here, and the card says why.
 */
const { t } = useI18n()
const auth = useAuthStore()
const orgs = useOrgStore()
const on = computed(() => !!auth.user?.has_two_factor)
const required = computed(() => !!auth.user?.require_2fa)

const { setup, codes, error, busy, run, start, confirm: confirmCode, copyCodes } = useTwoStepSetup()
const code = ref('')
const password = ref('')

async function begin() {
  code.value = ''
  await start()
}

const confirm = () => confirmCode(code.value)

const newCodes = () => run(async () => {
  codes.value = await accountSecurityApi.newRecoveryCodes(password.value)
  password.value = ''
}, 'password')

const turnOff = () => run(async () => {
  await accountSecurityApi.disableTwoFactor(password.value)
  password.value = ''
  codes.value = []
  await auth.loadProfile()
  toast(t('auth.twoStep.turnedOff'), '', 'ShieldOff')
}, 'password')
</script>

<template>
  <Card id="two-step" class="grid gap-3 p-4 sm:p-5" data-testid="two-step">
    <div>
      <h3 class="flex items-center gap-2 font-semibold">
        {{ t('auth.twoStep.title') }}
        <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="on ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'">{{ on ? t('auth.twoStep.appOn') : t('auth.twoStep.emailOn') }}</span>
      </h3>
      <p class="text-xs text-muted-foreground">{{ on ? t('auth.twoStep.onHint') : t('auth.twoStep.offHint') }}</p>
    </div>

    <!-- the recovery codes, shown once after setting up or making new ones -->
    <div v-if="codes.length" class="grid gap-2 rounded-md border bg-muted/40 p-3" data-testid="recovery-codes">
      <p class="text-sm font-medium">{{ t('auth.twoStep.codesTitle') }}</p>
      <p class="text-xs text-muted-foreground">{{ t('auth.twoStep.codesHint') }}</p>
      <ul class="grid grid-cols-2 gap-1 font-mono text-sm">
        <li v-for="c in codes" :key="c">{{ c }}</li>
      </ul>
      <div class="flex flex-wrap gap-2">
        <Button type="button" variant="outline" size="sm" @click="copyCodes"><Icon name="Copy" :size="14" />{{ t('auth.twoStep.copy') }}</Button>
        <Button type="button" size="sm" @click="codes = []">{{ t('auth.twoStep.saved') }}</Button>
      </div>
    </div>

    <!-- off: set up an app -->
    <template v-if="!on">
      <div v-if="!setup"><Button type="button" :disabled="busy" @click="begin"><Icon name="Smartphone" :size="14" />{{ t('auth.twoStep.setUp') }}</Button></div>
      <form v-else class="grid gap-3" data-testid="two-step-setup" @submit.prevent="confirm">
        <ol class="grid list-decimal gap-1 pl-5 text-sm">
          <li>{{ t('auth.twoStep.step1') }}</li>
          <li>{{ t('auth.twoStep.step2') }}</li>
        </ol>
        <img :src="setup.qr_svg" :alt="t('auth.twoStep.qrAlt')" width="180" height="180" class="rounded-md border bg-white" />
        <p class="text-xs text-muted-foreground">{{ t('auth.twoStep.manual') }} <code class="break-all font-mono text-foreground">{{ setup.secret }}</code></p>
        <div class="grid gap-1.5">
          <label for="two-step-code" class="text-sm font-medium">{{ t('auth.twoStep.code') }}</label>
          <div class="flex flex-wrap gap-2">
            <Input id="two-step-code" v-model="code" class="w-40" inputmode="numeric" autocomplete="one-time-code" maxlength="6" :aria-invalid="!!error" />
            <Button type="submit" :disabled="busy || code.trim().length !== 6">{{ t('auth.twoStep.confirm') }}</Button>
            <Button type="button" variant="ghost" :disabled="busy" @click="setup = null">{{ t('auth.twoStep.cancel') }}</Button>
          </div>
        </div>
        <p v-if="error" class="text-xs text-destructive" role="alert">{{ error }}</p>
      </form>
      <p v-if="error && !setup" class="text-xs text-destructive" role="alert">{{ error }}</p>
    </template>

    <!-- on: new recovery codes, or back to emailed codes; both ask for the password -->
    <form v-else class="grid gap-1.5" @submit.prevent>
      <label for="two-step-password" class="text-sm font-medium">{{ t('auth.twoStep.password') }}</label>
      <Input id="two-step-password" v-model="password" type="password" autocomplete="current-password" class="max-w-xs" :aria-invalid="!!error" />
      <p v-if="error" class="text-xs text-destructive" role="alert">{{ error }}</p>
      <div class="mt-1 flex flex-wrap gap-2">
        <Button type="button" variant="outline" :disabled="busy || !password" @click="newCodes">{{ t('auth.twoStep.newCodes') }}</Button>
        <Button v-if="!required" type="button" variant="destructive" :disabled="busy || !password" @click="turnOff">{{ t('auth.twoStep.turnOff') }}</Button>
      </div>
      <p v-if="required" class="mt-1 flex items-start gap-2 text-xs text-muted-foreground" data-testid="two-step-required"><Icon name="Lock" :size="14" class="mt-0.5 shrink-0" />{{ t('auth.twoStep.required', { org: orgs.current?.name ?? '' }) }}</p>
    </form>
  </Card>
</template>
