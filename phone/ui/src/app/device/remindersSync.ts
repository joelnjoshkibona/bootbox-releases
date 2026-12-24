import { IS_APP } from '@/app/lib/native'
import { modules, type ModuleDefinition } from '@/app/modules'
import { appLog } from '@/app/device/log'
import { reminders } from '@/app/device/reminders'

/**
 * Sends each module's reminder plan to the phone (B5). A module that declares `reminders: { family, plan }` in its module.ts is
 * asked for its WHOLE plan when the app opens and each time it comes back to the front; the phone schedules those and cancels
 * the family's others. A module whose plan cannot be built (no signal, no data yet) keeps the reminders the phone already has.
 */
export async function syncReminders(mods: ModuleDefinition[] = modules): Promise<void> {
  if (!IS_APP) return
  for (const m of mods) {
    if (!m.reminders) continue
    try {
      const plan = await m.reminders.plan()
      const r = await reminders.plan(m.reminders.family, plan)
      appLog.info('reminders', `${m.reminders.family}: ${r.scheduled} scheduled, ${r.canceled} canceled`)
    } catch (e) {
      appLog.warn('reminders', `${m.reminders.family}: kept as they were (${e instanceof Error ? e.message : 'no plan'})`)
    }
  }
}
