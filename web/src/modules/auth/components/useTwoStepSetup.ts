import { toast } from '@/components/app/toast'
import { ApiError } from '@/app/lib/api'
import { accountSecurityApi, type TwoFactorSetup } from '@/app/lib/accountSecurityApi'
import { downloadFile } from '@/app/lib/shareFile'
import { useAuthStore } from '@/app/stores/auth'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * Setting up an authenticator app, shared by Profile and the step an organization that requires the app shows first:
 * start (the QR code and its key), confirm with the app's first code (the profile is reloaded, so what the
 * organization was waiting for is gone), then the recovery codes, shown once, to copy or download.
 */
export function useTwoStepSetup() {
  const { t } = useI18n()
  const auth = useAuthStore()

  const setup = ref<TwoFactorSetup | null>(null)
  const codes = ref<string[]>([])
  const error = ref('')
  const busy = ref(false)

  /** Runs one request; a refusal shows the server's words for `field`. Answers whether it went through. */
  async function run(work: () => Promise<void>, field: string): Promise<boolean> {
    error.value = ''
    busy.value = true
    try {
      await work()
      return true
    } catch (e) {
      error.value = e instanceof ApiError ? (e.errors[field]?.[0] ?? e.message) : t('auth.profile.failed')
      return false
    } finally {
      busy.value = false
    }
  }

  const start = () => run(async () => {
    setup.value = await accountSecurityApi.startTwoFactor()
  }, 'code')

  const confirm = (code: string) => run(async () => {
    codes.value = await accountSecurityApi.confirmTwoFactor(code.trim())
    setup.value = null
    await auth.loadProfile()
    toast(t('auth.twoStep.turnedOn'), '', 'ShieldCheck')
  }, 'code')

  async function copyCodes() {
    await navigator.clipboard?.writeText(codes.value.join('\n'))
    toast(t('auth.twoStep.copied'), '', 'Copy')
  }

  function downloadCodes() {
    downloadFile(new Blob([`${codes.value.join('\n')}\n`], { type: 'text/plain' }), 'recovery-codes.txt')
    toast(t('auth.twoStep.downloaded'), 'recovery-codes.txt', 'Download')
  }

  return { setup, codes, error, busy, run, start, confirm, copyCodes, downloadCodes }
}
