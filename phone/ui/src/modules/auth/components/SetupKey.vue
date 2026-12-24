<script setup lang="ts">
import type { TwoFactorSetup } from '@/app/backend'
import { openOutside } from '@/app/device/share'
import { IS_APP } from '@/app/lib/native'
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { keyGroups } from '../pages/account'
import { useCopyShare } from '../pages/useTwoStepSetup'

/**
 * The setup key for an authenticator app on this same phone, which cannot scan its own screen: the key with Copy, Open
 * in authenticator app (the otpauth:// link the server gives, opened by the system's link opener), and a QR only when
 * asked, for another device.
 */
const props = defineProps<{ setup: TwoFactorSetup }>()
const { t } = useI18n()
const { copy } = useCopyShare()
const qr = ref(false)

/** in the app the system opens the link in the authenticator app; in a browser the link is followed as it is */
async function openApp(e: MouseEvent) {
  if (!IS_APP) return
  e.preventDefault()
  if (!(await openOutside(props.setup.otpauth_url))) toast(t('account.twoStep.noApp'), t('account.twoStep.noAppBody'), 'CircleAlert')
}
</script>

<template>
  <div class="mt-3 flex items-center gap-2 rounded-md border bg-muted/50 px-3 py-2">
    <code class="min-w-0 flex-1 break-all font-mono text-sm font-semibold tracking-wider" :aria-label="t('account.twoStep.key')" data-testid="setup-key">{{ keyGroups(setup.secret) }}</code>
    <Btn v="outline" size="md" @click="copy(setup.secret, t('account.twoStep.keyCopied'))"><Icon name="Copy" :size="15" />{{ t('account.twoStep.copy') }}</Btn>
  </div>
  <a :href="setup.otpauth_url" class="press mt-3 inline-flex h-9 w-full items-center justify-center gap-2 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground shadow-sm" data-testid="open-authenticator" @click="openApp"><Icon name="ExternalLink" :size="16" />{{ t('account.twoStep.open') }}</a>
  <button type="button" class="press mt-3 flex w-full items-center justify-center gap-1.5 text-sm font-medium text-primary" :aria-expanded="qr" @click="qr = !qr"><Icon name="QrCode" :size="16" />{{ qr ? t('account.twoStep.hideQr') : t('account.twoStep.showQr') }}</button>
  <div v-if="qr" class="mt-3 grid place-items-center gap-2">
    <img :src="setup.qr_svg" width="168" height="168" class="rounded-md border bg-white" :alt="t('account.twoStep.qrAlt')" />
    <p class="text-center text-xs text-muted-foreground">{{ t('account.twoStep.qrText') }}</p>
  </div>
</template>
