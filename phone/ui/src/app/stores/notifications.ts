import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { NotificationRow } from '@/modules/notifications/api'
import { backend, has } from '@/app/backend'

/**
 * The signed-in user's bell: GET /my-notifications?limit=6 gives their six newest notifications and the
 * unread count of all of theirs. OrgLayout polls it every 60 seconds and after every write that
 * may raise one (`refreshSoon`, called from the API client's write hook); opening an item marks it read at once.
 */
export const useNotificationsStore = defineStore('notifications', () => {
  const items = ref<NotificationRow[]>([])
  const unread = ref(0)
  const loaded = ref(false)

  async function load(): Promise<void> {
    // a backend without notifications has no bell; nothing is asked
    if (!has('notifications')) {
      loaded.value = true
      return
    }
    const res = await backend().notifications(6)
    items.value = res.items
    unread.value = res.unread
    loaded.value = true
  }

  /** Marks one of the reader's notifications read right away (the bell must not wait for the network) and tells the server. */
  async function markRead(uuid: string): Promise<void> {
    const n = items.value.find((x) => x.uuid === uuid)
    if (n && !n.read_at) {
      n.read_at = new Date().toISOString()
      unread.value = Math.max(0, unread.value - 1)
    }
    try {
      await backend().markNotificationRead(uuid)
    } catch {
      /* the next load shows the server's truth */
    }
  }

  /** After a write (an approval, a report…) a notification may have been raised: reload once things settle. */
  let soon: ReturnType<typeof setTimeout> | null = null
  function refreshSoon(ms = 1500) {
    if (!loaded.value) return
    if (soon) clearTimeout(soon)
    soon = setTimeout(() => {
      soon = null
      void load().catch(() => undefined)
    }, ms)
  }

  function clear() {
    if (soon) clearTimeout(soon)
    soon = null
    items.value = []
    unread.value = 0
    loaded.value = false
  }

  return { items, unread, loaded, load, markRead, refreshSoon, clear }
})
