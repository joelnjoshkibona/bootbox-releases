import { computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/app/stores/auth'

/**
 * A form's button words while its save, or its Delete, waits for approval: "Request to save", "Request to create" and
 * "Request to delete"; null when it does not wait and the button says its own word.
 *
 *   const waits = useWaits('Tasks', () => !!props.row)
 *   the button: {{ waits.save ?? its own word }}   remove(): const yes = waits.remove || (await ask({ … })), as asking is the question
 */
export function useWaits(module: string, editing: () => boolean): { save: string | null; remove: string | null } {
  const { t } = useI18n()
  const auth = useAuthStore()
  return reactive({
    save: computed(() => (auth.waits(`${module}.${editing() ? 'edit' : 'create'}`) ? t(editing() ? 'phone.record.requestSave' : 'phone.record.requestCreate') : null)),
    remove: computed(() => (auth.waits(`${module}.delete`) ? t('phone.record.request') : null)),
  })
}
