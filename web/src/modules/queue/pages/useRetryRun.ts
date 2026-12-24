import { toast } from '@/components/app/toast'
import { openModal } from '@/app/composables/useModal'
import { orgPath } from '@/app/lib/menus'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import RetryRunDialog from '@/modules/queue/pages/RetryRunDialog.vue'

/** A run's page, carrying `back` so its breadcrumb returns to the list as it was (filters, page). */
export function runLocation(slug: string, uuid: string, back?: string) {
  return { path: orgPath(slug, `/queue/${uuid}`), query: back ? { back } : {} }
}

/**
 * Retry flow shared by the list's row action and the run page's header button: confirm dialog, then a toast and the
 * new run's page. `back` is what the run pages carry as their way back to the list.
 */
export function useRetryRun(back: () => string | undefined) {
  const { t } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const slug = computed(() => String(route.params.org))
  const go = (uuid: string) => void router.push(runLocation(slug.value, uuid, back()))

  function retry(run: { uuid: string; label: string }) {
    openModal(RetryRunDialog, {
      uuid: run.uuid,
      job: run.label,
      onDone: (newUuid: string) => {
        toast(t('queue.retryDone'), t('queue.retryDoneBody'), 'RotateCw')
        go(newUuid)
      },
      onOpen: go,
    })
  }
  return { retry }
}
