import type { ViewAsStart } from '@/components/app/view-as'
import { toast } from '@/components/app/toast'
import { closeCurtain, openCurtain } from '@/app/composables/useCurtain'
import { openModal } from '@/app/composables/useModal'
import { orgPath } from '@/app/lib/menus'
import { useViewAsStore } from '@/app/stores/viewAs'
import { reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import PreviewRoleDialog from '@/modules/roles/pages/PreviewRoleDialog.vue'
import type { RoleRow } from '@/modules/roles/pages/roles'

/** A main role's key: the platform's or a product's own. */
type Main = string

/**
 * "Preview this role": starts View as in role mode (POST /view-as/start). A main role starts straight away; a
 * custom role asks for the main role and location it is given at first. Mirrors the shell's own start: curtain,
 * then the dashboard, then a toast.
 */
export function usePreviewRole() {
  const { t } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const viewAs = useViewAsStore()

  async function start(input: ViewAsStart): Promise<boolean> {
    await closeCurtain()
    try {
      const current = await viewAs.start(input, route.fullPath)
      // View as (a user or a role preview) opens on the Dashboard.
      await router.push(orgPath(String(route.params.org), '/'))
      if (current.mode === 'role') toast(t('viewAs.toast.previewing', { name: current.name }), t('viewAs.toast.previewBody'), 'ScanEye')
      else toast(t('viewAs.viewing', { name: current.name }), t('viewAs.toast.viewingBody'), 'Eye')
      return true
    } catch {
      return false
    } finally {
      void openCurtain()
    }
  }

  const run = (input: { main_role: Main; role_uuid?: string; location_uuid?: string }) => start({ mode: 'role', ...input })
  const viewUser = (userUuid: string, locationUuid?: string) => void start({ mode: 'user', user_uuid: userUuid, ...(locationUuid ? { location_uuid: locationUuid } : {}) })

  function preview(role: RoleRow) {
    if (role.locked) return
    if (role.is_main) {
      void run({ main_role: role.main_key ?? role.name.toLowerCase() })
      return
    }
    const state = reactive({
      role,
      starting: false,
      error: '',
      onStart: async (input: { main_role: Main; location_uuid: string }) => {
        state.starting = true
        state.error = ''
        const ok = await run({ ...input, role_uuid: role.uuid })
        state.starting = false
        if (ok) handle.close()
        else state.error = t('roles.preview.failed')
      },
    })
    const handle = openModal(PreviewRoleDialog, state)
  }

  return { preview, viewUser }
}
