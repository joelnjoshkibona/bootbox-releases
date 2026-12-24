import { computed, type ComputedRef, type MaybeRefOrGetter, toValue } from 'vue'
import { useI18n } from 'vue-i18n'
import { extraTabsOf, withExtraTabs, type ExtraTab } from '@/app/recordModules'
import { useAuthStore } from '@/app/stores/auth'
import type { DetailsTab } from '@/components/app/module-page/types'

/**
 * A details page's tabs with the tabs other modules add to it (ModuleDefinition.extraTabs): its own tabs, then the
 * added ones the user may see, then History. Pass the result to CoreModulePage as `tabs` (and to useTabQuery), and
 * the page's module key as `record-module`, which draws the added tabs.
 *
 *   const tabs = useExtraTabs('Locations', () => [{ key: 'overview', … }, …, { key: 'history', … }])
 */
export function useExtraTabs(moduleKey: string, own: MaybeRefOrGetter<DetailsTab[]>): ComputedRef<DetailsTab[]> {
  const { t } = useI18n()
  const auth = useAuthStore()
  return computed(() => {
    const added = visibleExtraTabs(moduleKey, (p) => auth.can(p)).map((x) => ({ key: x.key, label: t(x.label) }))
    return withExtraTabs(toValue(own), added)
  })
}

/** The added tabs of one page that a user holding `can` may see. */
export function visibleExtraTabs(moduleKey: string | undefined, can: (permission: string) => boolean): ExtraTab[] {
  return extraTabsOf(moduleKey).filter((x) => !x.permission || can(x.permission))
}
