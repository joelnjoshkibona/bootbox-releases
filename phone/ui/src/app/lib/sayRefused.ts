import { i18n } from '@/app/i18n'
import { apiHooks } from '@/app/lib/api'
import { dismissToast, toast } from '@/components/app/toast'

let shown: { message: string; id: string | number } | null = null

/** Shows why the server refused a save. Several saves refused for the same reason leave one message. */
export function sayRefused(message: string): void {
  if (shown?.message === message) dismissToast(shown.id)
  shown = { message, id: toast(i18n.global.t('toast.refused'), { description: message, icon: 'ShieldAlert', tone: 'danger', duration: 8000 }) }
}

/** Every save of the app passes api(), so every form says it the same way (main.ts). */
export function startSayRefused(): void {
  apiHooks.onRefused = sayRefused
}
