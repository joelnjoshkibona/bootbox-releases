import { backend, type TwoFactorSetup } from '@/app/backend'
import { shareText } from '@/app/device/share'
import { useAuthStore } from '@/app/stores/auth'
import { toast } from '@/components/app/toast'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { codesText, serverError } from './account'

/**
 * Setting up an authenticator app on this phone, wherever it is asked for (Profile › Two-step verification, and the
 * step an organization that requires it shows first): the key from the server, the app's first code that turns it on,
 * then the recovery codes, shown once. POST /profile/two-factor, then /confirm.
 */
export function useTwoStepSetup() {
  const { t } = useI18n()
  const auth = useAuthStore()
  const step = ref<'' | 'key' | 'code' | 'codes'>('')
  const setup = ref<TwoFactorSetup | null>(null)
  const code = ref('')
  const codes = ref<string[]>([])
  const error = ref('')
  const busy = ref(false)
  const account = () => backend().account!

  async function start() {
    if (busy.value) return
    busy.value = true
    error.value = ''
    try {
      setup.value = await account().startTwoFactor()
      code.value = ''
      step.value = 'key'
    } catch (e) {
      error.value = serverError(e, [], t('account.twoStep.failed')).message
    } finally {
      busy.value = false
    }
  }

  /** The app's first code turns it on; a wrong one says so and empties the boxes. */
  async function turnOn() {
    if (busy.value || code.value.length !== 6) return
    busy.value = true
    error.value = ''
    try {
      codes.value = await account().confirmTwoFactor(code.value)
      // the profile first, so whatever follows the codes (the organization the step held back) knows it is done
      await auth.loadProfile().catch(() => undefined)
      setup.value = null
      step.value = 'codes'
    } catch (e) {
      error.value = serverError(e, ['code'], t('account.twoStep.failed')).message
      code.value = ''
    } finally {
      busy.value = false
    }
  }

  return { step, setup, code, codes, error, busy, start, turnOn }
}

/** Copy and Share of the setup key and the recovery codes. */
export function useCopyShare() {
  const { t } = useI18n()
  const shareTitle = computed(() => t('account.twoStep.codesShareTitle', { product: t('shell.brand') }))

  async function copy(text: string, done: string) {
    try {
      await navigator.clipboard.writeText(text)
      toast(done, '', 'Copy')
    } catch {
      toast(t('account.twoStep.copyFailed'), '', 'CircleAlert')
    }
  }

  async function shareCodes(codes: string[]) {
    const r = await shareText(codesText(codes, shareTitle.value), shareTitle.value)
    if (r === 'failed') toast(t('account.twoStep.shareFailed'), '', 'CircleAlert')
  }

  return { shareTitle, copy, shareCodes }
}
