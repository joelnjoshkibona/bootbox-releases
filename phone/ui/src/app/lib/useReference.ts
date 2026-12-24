import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { lastFailure } from '@/app/lib/api'

/** The Reference line of a failure card ("Reference 7f3c9a1e"), when the server failed the request it is about; empty otherwise. */
export function useReference(failed: () => boolean) {
  const { t } = useI18n()
  const id = ref('')
  watch(failed, (now) => (id.value = now && Date.now() - lastFailure.at < 2000 ? lastFailure.reference : ''), { immediate: true })
  return computed(() => (id.value ? t('phone.common.reference', { id: id.value }) : ''))
}
