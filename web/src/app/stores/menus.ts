import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { backend } from '@/app/backend'
import { apiContext } from '@/app/lib/api'
import { accessFor, toMenuNodes, type ApiMenu, type PageAccess } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'

/** The signed-in user's menu tree for the current organization (GET /menus/mine). */
export const useMenusStore = defineStore('menus', () => {
  const tree = ref<ApiMenu[]>([])
  const loaded = ref(false)
  /** The organization this tree was loaded for. */
  const loadedFor = ref<string | null>(null)

  /** The sidebar's MenuNode tree (organization-relative leaf routes). */
  const nodes = computed(() => toMenuNodes(tree.value))

  async function load(): Promise<void> {
    tree.value = await backend().menus()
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
