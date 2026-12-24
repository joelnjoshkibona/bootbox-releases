import { modules } from '@/app/modules'
import { useAuthStore } from '@/app/stores/auth'
import { useBatch, type BatchController } from '@/components/app/list-card'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { orgPath } from '@/app/lib/menus'

type BatchList<T> = Parameters<typeof useBatch<T>>[0]

/**
 * the module's declared actions marked `bulk`, on its list's batch bar (POST /{path}/bulk-action), each for
 * users holding {Module}.bulkAction and the action's own permission. A module without any gets no batch mode.
 */
export function useDeclaredBatch<T>(list: BatchList<T>, o: { module: string; path: string; noun: string; usable?: () => boolean }): BatchController | null {
  const { t } = useI18n()
  const auth = useAuthStore()
  const router = useRouter()
  const bulk = (modules.find((m) => m.key === o.module)?.actions ?? []).filter((a) => a.bulk)
  if (!bulk.length) return null
  return useBatch(list, {
    endpoint: `/${o.path}`,
    noun: o.noun,
    usable: () => !auth.viewAs && (o.usable?.() ?? true),
    actions: bulk.map((a) => ({
      key: a.key,
      label: t(a.label),
      icon: a.icon,
      danger: a.danger,
      typeYes: a.danger,
      allowed: () => auth.can(`${o.module}.bulkAction`) && auth.can(a.permission ?? `${o.module}.${a.key}`),
    })),
    openRun: (uuid) => void router.push(orgPath(String(router.currentRoute.value.params.org), `/reports/runs/${uuid}`)),
  })
}
