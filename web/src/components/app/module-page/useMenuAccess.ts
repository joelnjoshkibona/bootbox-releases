import { toast } from '@/components/app/toast'
import { backend } from '@/app/backend'
import { api } from '@/app/lib/api'
import { orgPath, segmentOf, type PageAccess } from '@/app/lib/menus'
import { modules as registered, type ModuleDefinition } from '@/app/modules'
import { useAuthStore } from '@/app/stores/auth'
import { useMenusStore } from '@/app/stores/menus'
import { useOrgStore } from '@/app/stores/org'
import { computed, ref, toValue, watch, type MaybeRefOrGetter } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { NotSavedYet } from '@/app/lib/held'

/**
 * The access decision for /:org/<menu route>, shared by the generic ModulePage and every real page added as an
 * explicit /:org child: the menu leaf for the segment, whether the user may open it (`access`: ok / denied / unknown),
 * and the Request access flow behind the No access page (POST /access-requests). `segment` defaults to the first
 * path segment under the organization, so a page needs no argument.
 */
/**
 * a module that lives only as another's tab has no menu entry, yet its own page is still opened by its address (a
 * record dialog's View full page, a link): with no leaf, the module whose `path` is the segment stands in, gated by its
 * list permission. Exported for the tests.
 */
export function moduleAccess(segment: string, can: (permission: string) => boolean, title: (m: ModuleDefinition) => string, mods: readonly ModuleDefinition[] = registered): PageAccess {
  const m = mods.find((x) => x.path && x.path === segment)
  if (!m) return { kind: 'unknown' }
  const permission = `${m.key}.list`
  const found = { leaf: { id: `module:${m.key}`, title: title(m), route: m.path, permission } }
  return can(permission) ? { kind: 'ok', found } : { kind: 'denied', found }
}

export function useMenuAccess(segment?: MaybeRefOrGetter<string | undefined>) {
  const { t } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const menus = useMenusStore()
  const orgs = useOrgStore()

  const slug = computed(() => orgs.slug ?? '')
  const seg = computed(() => toValue(segment) ?? (route.params.section ? String(route.params.section) : segmentOf(route.path, slug.value)))
  const auth = useAuthStore()
  const access = computed(() => {
    const a = menus.access(seg.value)
    return a.kind !== 'unknown' ? a : moduleAccess(seg.value, auth.can, (m) => (m.label ? t(m.label) : m.key))
  })
  const found = computed(() => (access.value.kind === 'unknown' ? null : access.value.found))

  const requested = ref(false)
  const requesting = ref(false)
  watch(seg, () => (requested.value = false))

  async function request() {
    const leaf = found.value?.leaf
    if (!leaf?.permission || requesting.value) return
    requesting.value = true
    try {
      await api('/access-requests', { method: 'POST', body: { permission: leaf.permission, page: leaf.title } })
      requested.value = true
      toast(t('states.noAccess.sentTitle'), t('states.noAccess.sentBody', { org: orgs.current?.name ?? '' }), 'Send')
    } catch (e) {
      if (!(e instanceof NotSavedYet)) toast(t('states.noAccess.sendFailed'), { tone: 'danger', icon: 'CircleAlert' })
    } finally {
      requesting.value = false
    }
  }
  const home = () => router.push(orgPath(slug.value, '/'))

  /** Request access needs a backend that takes access requests. */
  const canRequest = backend().capabilities.accessRequests

  return { segment: seg, access, found, requested, requesting, request, home, canRequest, organization: computed(() => orgs.current?.name) }
}
