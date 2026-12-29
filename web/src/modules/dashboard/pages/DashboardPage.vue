<script setup lang="ts">
import { KpiTile } from '@/components/app/kpi-tile'
import { backend } from '@/app/backend'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { collectDashboardWidgets } from '@/app/modules'
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useMenusStore } from '@/app/stores/menus'
import type { MenuNode } from '@/components/app/sidebar/menu'
import { useI18n } from 'vue-i18n'

/*
 * Home: the organization's name, a greeting, the cards modules declare (`dashboardWidgets` in their module.ts: a
 * product's, then Approvals' Waiting for you and Asked of you) and the platform's figures from GET /dashboard/stats:
 * users, roles, background work and notifications.
 */
interface Stats {
  users?: { total: number; active: number; new_this_week: number }
  access?: { total_roles: number; total_permissions: number }
  notifications?: { total: number; pending: number; failed: number }
  queue?: { pending: number; running: number; completed_today: number; failed_today: number }
  /** the figures modules add (module.json "dashboard_figures"), already allowed for this user and in their language */
  figures?: { key: string; label: string; icon: string; value: number | string; hint: string | null }[]
}

const { t } = useI18n()
const auth = useAuthStore()
const orgs = useOrgStore()

const org = computed(() => orgs.current)
const hour = new Date().getHours()
const greeting = computed(() => t(hour < 12 ? 'dashboard.greeting.morning' : hour < 17 ? 'dashboard.greeting.afternoon' : 'dashboard.greeting.evening'))
const firstName = computed(() => (auth.viewAs?.name ?? auth.user?.name ?? '').split(' ')[0])
const context = computed(() => (auth.viewAs ? t('dashboard.asSees', { name: auth.viewAs.name }) : (org.value?.name ?? '')))

/** The modules' own cards (a product's "Your work"), for the users who may see them. */
const widgets = computed(() => collectDashboardWidgets().filter((w) => (!w.permission || auth.can(w.permission)) && (!w.shown || w.shown())))

const stats = ref<Stats | null>(null)
/** the parts of Home this backend can serve. */
const caps = backend().capabilities
// A product that switched the Dashboard off opens the organization on the first page its menu offers instead.
const route = useRoute()
const router = useRouter()
function firstLink(nodes: MenuNode[]): string | null {
  for (const n of nodes) {
    if (n.visible === false) continue
    if (n.route && (!n.permission || useAuthStore().can(n.permission))) return n.route
    const inner = firstLink(n.children ?? [])
    if (inner) return inner
  }
  return null
}

onMounted(async () => {
  if (!useAuthStore().feature('dashboard')) {
    const menus = useMenusStore()
    if (!menus.loaded) await menus.load()
    const to = firstLink(menus.nodes)
    if (to) void router.replace(`/${String(route.params.org)}/${to.replace(/^\//, '')}`)
    return
  }
  if (!caps.platformStats) return
  try {
    stats.value = payload<Stats>(await api('/dashboard/stats'))
  } catch {
    stats.value = {}
  }
})

const tiles = computed(() => {
  const s = stats.value
  if (!s) return []
  return [
    auth.can('Users.list') && s.users ? { key: 'users', icon: 'Users', label: t('dashboard.tiles.users'), value: s.users.active, sub: t('dashboard.tiles.usersSub', { n: s.users.new_this_week }) } : null,
    auth.can('Roles.list') && s.access ? { key: 'roles', icon: 'ShieldCheck', label: t('dashboard.tiles.roles'), value: s.access.total_roles, sub: t('dashboard.tiles.rolesSub', { n: s.access.total_permissions }) } : null,
    auth.can('QueueManager.list') && s.queue ? { key: 'queue', icon: 'ListChecks', label: t('dashboard.tiles.queue'), value: s.queue.pending + s.queue.running, sub: t('dashboard.tiles.queueSub', { n: s.queue.failed_today }) } : null,
    auth.can('Notifications.list') && s.notifications ? { key: 'notifications', icon: 'Bell', label: t('dashboard.tiles.notifications'), value: s.notifications.pending, sub: t('dashboard.tiles.notificationsSub', { n: s.notifications.failed }) } : null,
    ...(s.figures ?? []).map((f) => ({ key: `figure:${f.key}`, icon: f.icon, label: f.label, value: f.value, sub: f.hint ?? undefined })),
  ].filter((x): x is NonNullable<typeof x> => x !== null)
})
</script>

<template>
  <div class="page-detail grid grid-cols-[minmax(0,1fr)] gap-5" data-testid="dashboard">
    <div>
      <p class="text-sm text-muted-foreground">{{ context }}</p>
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('dashboard.hello', { greeting, name: firstName }) }}</h2>
    </div>
    <component :is="w.component" v-for="w in widgets" :key="w.key" />
    <!-- the tiles share the row whatever their number: two a row on a phone, an odd last one full width;
         from sm they fill the row, so three tiles on a laptop or XXL don't sit in its first half -->
    <div v-if="tiles.length" class="grid grid-cols-2 gap-3 [&>:last-child:nth-child(odd)]:col-span-2 sm:grid-cols-[repeat(auto-fit,minmax(13rem,1fr))] sm:[&>:last-child:nth-child(odd)]:col-span-1">
      <KpiTile v-for="tile in tiles" :key="tile.key" :icon="tile.icon" :label="tile.label" :value="tile.value" :hint="tile.sub" />
    </div>
  </div>
</template>
