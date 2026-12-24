import { computed, type ComputedRef, type MaybeRefOrGetter, toValue } from 'vue'
import { useI18n } from 'vue-i18n'
import { declaredList, type DeclaredList, type DeclaredRowAction } from '@/app/extensions'
import { modules } from '@/app/modules'
import { useAuthStore } from '@/app/stores/auth'
import type { ListColumn } from '@/components/app/list-card/types'

/**
 * A list's own columns and row actions with what other modules declare for it (extendModule(key, { list })): columns
 * added after a named one, hidden or moved first, and row actions beside the list's own. Its sorts and default sort go
 * to useListQuery through `declaredSorts`.
 *
 *   const declared = useDeclaredList('Users', () => ({ columns: ownColumns.value, actions: [viewAs] }))
 *   <ListRows :columns="declared.columns" …><template #actions="{ row }"><RowActions :actions="declared.actions" :row :list /></template>
 */
export function useDeclaredList<Row>(module: string, own: MaybeRefOrGetter<{ columns: ListColumn<Row>[]; actions?: DeclaredRowAction<Row>[] }>): ComputedRef<DeclaredList<Row>> {
  const { t } = useI18n()
  const auth = useAuthStore()
  return computed(() => declaredList(module, toValue(own), modules, { can: (p) => auth.can(p), feature: (f) => auth.feature(f) }, t))
}

/** A list's sorts and default sort with what other modules declare for it, for useListQuery's options. */
export function declaredSorts(module: string, own: { sorts: { value: string; label: string }[]; defaultSort?: string }, t: (key: string) => string): { sorts: { value: string; label: string }[]; defaultSort?: string } {
  const all = declaredList(module, { columns: [], ...own }, modules, { can: () => true, feature: () => true }, t)
  return { sorts: all.sorts, defaultSort: all.defaultSort }
}
