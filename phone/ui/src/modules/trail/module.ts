import { defineModule, modules } from '@/app/modules'
import type { Translate } from '@/app/device/health'
import { routes } from './routes'
import { TRAIL_ON, trail, trailHealth, wakeTrail } from './trail'

/**
 * Where this phone was — recording where the user goes (a foreground service, with the app closed too) and a
 * map of one day at a time. Positions stay on the phone. Off unless the app switches it on (APP_LOCATION_TRAIL=true and
 * the location plugin; docs/guide/10-phone-app.md).
 */
async function translator(): Promise<Translate> {
  // loaded when needed: the module list is read before the languages are
  const { i18n } = await import('@/app/i18n')
  const translate = (i18n.global as unknown as { t: (key: string, named: Record<string, unknown>) => string }).t
  return (key, named) => translate(key, named ?? {})
}
const wake = async () => wakeTrail(await translator())

export default defineModule({
  key: 'LocationTrail',
  enabled: TRAIL_ON,
  routes,
  menu: [{ key: 'trail', title: 'trail.menu', icon: 'MapPin', path: '/trail', group: 'you' }],
  health: trailHealth(() => modules.some((m) => !!m.reminders)),
  setup() {
    void wake()
    document.addEventListener('visibilitychange', () => !document.hidden && void wake())
  },
  onSignOut: () => trail.forget(),
})
