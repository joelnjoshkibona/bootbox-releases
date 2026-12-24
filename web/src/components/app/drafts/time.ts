import { intl } from '@/app/i18n'
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

/** "2 hours ago" and "12:41" for draft timestamps; the relative time refreshes every 20 seconds. */
export function useDraftTime() {
  const { t, locale } = useI18n()
  const now = ref(Date.now())
  let timer: ReturnType<typeof setInterval> | null = null
  onMounted(() => (timer = setInterval(() => (now.value = Date.now()), 20_000)))
  onBeforeUnmount(() => timer && clearInterval(timer))

  const toMs = (at: number | string) => (typeof at === 'number' ? at : Date.parse(at))
  function ago(at: number | string): string {
    const s = Math.max(0, Math.round((now.value - toMs(at)) / 1000))
    if (s < 60) return t('drafts.justNow')
    if (s < 3600) return t('drafts.minAgo', { n: Math.round(s / 60) })
    if (s < 86400) return t('drafts.hoursAgo', Math.round(s / 3600))
    return t('drafts.daysAgo', Math.round(s / 86400))
  }
  const clock = (at: number | string) => new Date(toMs(at)).toLocaleTimeString(intl(locale.value), { hour: '2-digit', minute: '2-digit' })
  return { ago, clock }
}
