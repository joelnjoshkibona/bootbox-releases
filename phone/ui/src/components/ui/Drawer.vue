<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useNotificationsStore } from '@/app/stores/notifications'
import { useOrgStore } from '@/app/stores/org'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { chrome } from '@/app/lib/chrome'
import { orgPath, root } from '@/app/lib/nav'
import { useMe } from '@/app/lib/session'
import { useEscape } from '@/app/lib/useEscape'
import { useLayerFocus } from '@/app/lib/useLayerFocus'
import { useWaiting } from '@/app/lib/waiting'
import { hasModule, homeModule, modules } from '@/app/modules'
import { DATA_MODE } from '@/app/data'

/**
 * The menu (phone kit Drawer): flat, grouped under labels, no dropdowns. What a user may not
 * open is left out, by permission (a viewer has no Users or Settings), and a group with nothing left
 * is left out too. Slides in from the left over the page and the tab bar; Escape (the phone's Back) closes it.
 */
interface Item { key: string; icon: string; path: string; perm?: string; badge?: 'waiting' | 'unread'; module?: string; title?: string; num?: () => number | undefined; qty?: () => number | undefined }
/* the platform's links; a module adds its own in its module.ts (`menu`), under its group (work by default) */
const PLATFORM: { key: string; items: Item[] }[] = [
  { key: 'manage', items: [{ key: 'waiting', icon: 'Hourglass', path: '/approvals', perm: 'Requests.list', badge: 'waiting', module: 'Approvals' }, { key: 'users', icon: 'UserCog', path: '/users', perm: 'Users.list', module: 'Users' }, { key: 'settings', icon: 'Settings', path: '/settings', perm: 'Settings.list', module: 'Settings' }, { key: 'sync', icon: DATA_MODE === 'phone' ? 'HardDrive' : 'RefreshCw', path: '/sync', module: 'Sync' }] },
  { key: 'you', items: [{ key: 'notifications', icon: 'Bell', path: '/notifications', perm: 'Notifications.list', badge: 'unread', module: 'Notifications' }, { key: 'notificationSettings', icon: 'BellRing', path: '/notification-settings', module: 'Notifications' }, { key: 'profile', icon: 'CircleUser', path: '/profile' }] },
]
const GROUPS: { key: string; items: Item[] }[] = (() => {
  const groups = PLATFORM.map((g) => ({ key: g.key, items: [...g.items] }))
  for (const m of modules) {
    for (const link of m.menu ?? []) {
      const key = link.group ?? 'work'
      let g = groups.find((x) => x.key === key)
      if (!g) groups.unshift((g = { key, items: [] }))
      g.items.push({ key: link.key, icon: link.icon, path: link.path, perm: link.perm, title: link.title, num: link.badge, qty: link.count })
    }
  }
  // the drawer leads with the group of the module that owns the first screen
  const lead = homeModule?.menu?.[0]?.group ?? (homeModule?.menu?.length ? 'work' : undefined)
  const at = lead ? groups.findIndex((g) => g.key === lead) : -1
  if (at > 0) groups.unshift(...groups.splice(at, 1))
  return groups
})()

const { t } = useI18n()
useEscape(() => chrome.drawer, () => (chrome.drawer = false))
const menu = ref<HTMLElement | null>(null)
const { keepTab } = useLayerFocus(() => chrome.drawer, menu)
const route = useRoute()
const orgs = useOrgStore()
const notifs = useNotificationsStore()
const { waiting } = useWaiting()
const { initials, name, email, can } = useMe()
const groups = computed(() => GROUPS.map((g) => ({ key: g.key, items: g.items.filter((i) => (!i.module || hasModule(i.module)) && (!i.perm || can(i.perm))) })).filter((g) => g.items.length))
// a page under a link's path (a request under /approvals) keeps that link current
const here = computed(() => route.path.replace(orgPath(), '') || '/')
// a link to the first screen (path '') is current only there, since every page's path starts with '/'
const current = (path: string) => (path ? here.value === path || here.value.startsWith(path + '/') : here.value === '/')
const open = (path: string) => root(path)
</script>

<template>
  <Teleport to="#phone-layers">
    <div v-if="chrome.drawer" class="pointer-events-auto absolute inset-0 z-[60]">
      <transition name="fade" appear><div class="absolute inset-0 bg-black/50" @click="chrome.drawer = false"></div></transition>
      <transition name="drawer" appear>
        <aside ref="menu" role="dialog" aria-modal="true" data-state="open" tabindex="-1" :aria-label="t('phone.drawer.label')" class="absolute inset-y-0 left-0 flex w-[304px] max-w-[88%] flex-col bg-background shadow-2xl outline-none" @keydown.tab="keepTab">
          <!-- the strip under the phone's clock stays plain: Android draws it for the theme, not for the shade -->
          <div class="shrink-0" :style="{ height: 'var(--sa-top)' }"></div>
          <div class="top shrink-0 px-5 py-5">
            <div class="flex items-center gap-3">
              <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-white/20 text-base font-bold">{{ initials }}</span>
              <div class="min-w-0"><p class="break-words text-base font-bold leading-tight">{{ name }}</p><p class="break-words text-xs text-white/75">{{ email }}</p></div>
            </div>
            <div class="mt-3 flex flex-wrap gap-1.5"><span v-if="orgs.current?.role" class="rounded-full bg-white/20 px-2.5 py-1 text-xs font-medium capitalize">{{ orgs.current.role }}</span><span class="rounded-full bg-white/20 px-2.5 py-1 text-xs font-medium">{{ orgs.current?.name }}</span></div>
          </div>
          <nav class="scroll min-h-0 flex-1 overflow-y-auto px-3 py-2" :style="{ paddingBottom: 'calc(12px + var(--sa-bottom))' }">
            <div v-for="g in groups" :key="g.key" class="py-1.5">
              <p class="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ t(`phone.drawer.groups.${g.key}`) }}</p>
              <button v-for="it in g.items" :key="it.key" type="button" :aria-current="current(it.path) ? 'page' : undefined" :class="['press flex h-9 w-full items-center gap-3 rounded-md px-3 text-left text-sm', current(it.path) ? 'bg-primary/10 font-semibold text-primary' : '']" @click="open(it.path)">
                <Icon :name="it.icon" :size="16" :class="current(it.path) ? '' : 'text-muted-foreground'" />
                <span class="min-w-0 flex-1 break-words">{{ it.title ? t(it.title) : it.key === 'sync' && DATA_MODE === 'phone' ? t('phone.sync.backupsTitle') : t(`phone.drawer.items.${it.key}`) }}</span>
                <span v-if="it.badge === 'waiting' && waiting" class="grid h-6 min-w-6 place-items-center rounded-full bg-warning/20 px-1.5 text-xs font-bold text-warning">{{ waiting }}</span>
                <span v-else-if="it.badge === 'unread' && notifs.unread" class="grid h-6 min-w-6 place-items-center rounded-full bg-destructive px-1.5 text-xs font-bold text-white">{{ notifs.unread }}</span>
                <span v-else-if="it.num?.()" class="grid h-6 min-w-6 place-items-center rounded-full bg-primary px-1.5 text-xs font-bold text-primary-foreground" data-testid="drawer-link-badge">{{ it.num() }}</span>
                <span v-else-if="it.qty?.()" class="text-xs tnum text-muted-foreground" data-testid="drawer-link-count">{{ it.qty() }}</span>
              </button>
            </div>
          </nav>
        </aside>
      </transition>
    </div>
  </Teleport>
</template>
