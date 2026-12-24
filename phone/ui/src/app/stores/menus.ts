import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { apiContext } from '@/app/lib/api'
import { backend, has } from '@/app/backend'
import { accessFor, toMenuNodes, type ApiMenu, type PageAccess } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'
import { ON_PHONE, remembered } from '@/app/lib/thisPhone'

/** The signed-in user's menu tree for the current organization (GET /menus/mine). */
export const useMenusStore = defineStore('menus', () => {
  const tree = ref<ApiMenu[]>([])
  const loaded = ref(false)
  /** The organization this tree was loaded for. */
  const loadedFor = ref<string | null>(null)

  /** The sidebar's MenuNode tree (organization-relative leaf routes). */
  const nodes = computed(() => toMenuNodes(tree.value))

  async function load(): Promise<void> {
    // on the phone the drawer is the modules' own links (app/modules.ts); there is no server menu.
    // neither when the backend serves none (capability serverMenus): the modules' links and the permissions decide.
    tree.value = ON_PHONE || !has('serverMenus') ? [] : await remembered(`menus.${apiContext.organization}`, () => backend().menus())
    loaded.value = true
    loadedFor.value = apiContext.organization
  }

  /** What /:org/<segment> shows for the current user. */
  function access(segment: string): PageAccess {
    const auth = useAuthStore()
    return accessFor(tree.value, segment, auth.can)
  }

  function clear() {
    tree.value = []
    loaded.value = false
    loadedFor.value = null
  }

  return { tree, loaded, loadedFor, nodes, load, access, clear }
})
