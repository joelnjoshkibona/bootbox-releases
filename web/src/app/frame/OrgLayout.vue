<script setup lang="ts">
import { NotificationSettingsSheet } from '@/components/app/approvals'
import { MyDraftsSheet } from '@/components/app/drafts'
import type { SearchFetcher, SearchGroup } from '@/components/app/header-search'
import { NewOrgDialog, type Org } from '@/components/app/org-switcher'
import { AppShell } from '@/components/app/shell'
import { sidebarRoute, type FooterItem } from '@/components/app/sidebar'
import { HowDoI } from '@/components/app/help'
import { toast } from '@/components/app/toast'
import { ConnectionNotice } from '@/components/app/states'
import { useRecordDialogLink } from '@/components/app/record-dialog'
import { useFormDialogLink } from '@/app/forms'
import { onChange, setChangeAudience } from '@/app/dialogs/changes'
import { ViewAsDialog, type ViewAsLoaders, type ViewAsUser, type ViewAsStart } from '@/components/app/view-as'
import { Button } from '@/components/ui/button'
import type { MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { closeCurtain, openCurtain } from '@/app/composables/useCurtain'
import { PageVeil } from '@/components/app/page-veil'
import { defaultDraftsClient } from '@/app/composables/useDraft'
import { backend } from '@/app/backend'
import { closeAll, openModal } from '@/app/composables/useModal'
import { pageTitle } from '@/app/composables/usePageTitle'
import { ApiError, api, apiHooks } from '@/app/lib/api'
import { connection } from '@/app/lib/connection'
import { findLeafBySegment, orgPath, relativePath, segmentOf } from '@/app/lib/menus'
import { searchResultTo } from '@/app/lib/searchLinks'
import { collectRecent, modules, type RecentLink } from '@/app/modules'
import { arrange, shellHeader, shellPlace } from '@/app/extensions'
import { useAuthStore } from '@/app/stores/auth'
import { useMenusStore } from '@/app/stores/menus'
import { useNotificationsStore } from '@/app/stores/notifications'
import { toOrg, useOrgStore } from '@/app/stores/org'
import { toBanner, useViewAsStore } from '@/app/stores/viewAs'
import { myChannelSettings, rowHref } from '@/app/notifications'
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, reactive, ref, watch, type Component } from 'vue'
import { useI18n } from 'vue-i18n'
import { languages } from '@/app/i18n'
import { setLanguage } from '@/app/i18n/language'
import { useRoute, useRouter } from 'vue-router'
import { NotSavedYet } from '@/app/lib/held'

/*
 * /:org layout (prototype ShellView): the app shell on real data. The route guard has already loaded the profile,
 * the menus and the organizations for this organization; this layout feeds them to AppShell, owns the shell's dialogs
 * (new organization, view as, notification settings, my drafts) and handles organization switching and View as with
 * the page curtain. The page below is keyed by organization (and View as session) so it reloads its data.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const orgs = useOrgStore()
const menus = useMenusStore()
const notifs = useNotificationsStore()
const viewAsStore = useViewAsStore()
/** the shell parts this backend can serve; the others are left out. */
const caps = backend().capabilities

const slug = computed(() => String(route.params.org))
const org = computed<Org>(() => (orgs.current ? toOrg(orgs.current) : { id: slug.value, name: slug.value, slug: slug.value, role: 'viewer' }))
const relative = computed(() => relativePath(route.path, slug.value))
const segment = computed(() => segmentOf(route.path, slug.value))
/* A tab-only module's pages mark their parent's entry (an item image marks Items) */
const sidebarCurrent = computed(() => sidebarRoute(relative.value, !!findLeafBySegment(menus.tree, segment.value), modules))
const title = computed(() => pageTitle.value ?? findLeafBySegment(menus.tree, segment.value)?.leaf.title ?? t('shell.dashboard'))
const banner = computed(() => toBanner(auth.viewAs))
const pageKey = computed(() => `${slug.value}:${auth.viewAs?.started_at ?? ''}`)
// the open record dialogs follow ?open= and write it back.
useRecordDialogLink()
// the open form (openForm) follows ?form= and writes it back.
useFormDialogLink()
// changes are heard by this user's other tabs in this organization only, and the sidebar's counts follow them
setChangeAudience(() => ({ organization: slug.value, user: auth.user?.uuid ?? null }))
let menuTimer: ReturnType<typeof setTimeout> | null = null
onChange('*', (c) => {
  if (c.repeat) return
  if (menuTimer) clearTimeout(menuTimer)
  menuTimer = setTimeout(() => void menus.load().catch(() => undefined), 800)
})
onBeforeUnmount(() => menuTimer && clearTimeout(menuTimer))

const userName = computed(() => auth.user?.name ?? '')
const initials = computed(() =>
  userName.value
    .split(' ')
    .filter(Boolean)
    .map((x) => x[0])
    .join('')
    .slice(0, 2)
    .toUpperCase(),
)

/* ---- navigation, footer */
// The Design system link is a development tool, like its page: dev builds only (prototype sidebar footer).
// Help and guides has its route, so it is the sidebar's active item on Help and on an article (as a menu entry would be)
// Other modules add items and hide the platform's by key (extendModule('Shell', { footer })).
const viewer = { can: (p: string) => auth.can(p), feature: (f: string) => auth.feature(f) }
const keyed = <T extends { id?: string | number }>(items: T[]) => items.map((i, n) => ({ ...i, key: String(i.id ?? `separator:${n}`) }))
const footer = computed<FooterItem[]>(() => {
  const declared = shellPlace('footer', modules, viewer)
  const own = keyed<FooterItem>([{ id: 'help', label: t('shell.help'), icon: 'LifeBuoy', route: '/help' }, ...(import.meta.env.DEV ? [{ id: 'design', label: t('shell.designSystem'), icon: 'Palette' }] : [])])
  return arrange(own, declared.add.map((i) => ({ id: i.key, key: i.key, after: i.after, label: t(i.label), icon: i.icon, route: i.to })), declared.hide, [])
})
/** An item another module added: its link inside the organization, or its action. */
/** The top bar's items other modules add, before How do I. */
const headerComponents = new Map<string, Component>()
const headerItems = computed(() =>
  shellHeader(modules, viewer).map((h) => {
    if (!headerComponents.has(h.key)) headerComponents.set(h.key, typeof h.component === 'function' && !('setup' in h.component) && !('render' in h.component) ? defineAsyncComponent(h.component as () => Promise<Component>) : (h.component as Component))
    return { key: h.key, component: headerComponents.get(h.key)! }
  }),
)
function runDeclared(place: 'userMenu' | 'footer', id: unknown): boolean {
  const item = shellPlace(place, modules, viewer).add.find((i) => i.key === id)
  if (!item) return false
  if (item.to) void router.push(orgPath(slug.value, item.to))
  else void item.run?.()
  return true
}
function onFooter(item: FooterItem) {
  if (runDeclared('footer', item.id)) return
  if (item.id === 'design') void router.push('/design')
  else if (item.id === 'help') void router.push(orgPath(slug.value, '/help'))
  else soon(item.label)
}

/* ---- How do I… lists the guides whose `screens:` name this route; Help and guides is the sidebar's foot link */
const helpScreen = computed(() => String(route.name ?? ''))
const helpLang = computed(() => String(locale.value).slice(0, 2))
const openHelpArticle = (id: string) => router.push(orgPath(slug.value, `/help/${id}`))
const soon = (label: string) => toast(label, t('shell.comingLater'), 'Info')
const navigate = (r: string) => router.push(orgPath(slug.value, r))

/* ---- search: GET /search groups come with org-relative routes ("users"); a result opens its record where it has one */
const searchFetcher: SearchFetcher = async (q, module, signal) => {
  const res = await api<{ data?: SearchGroup[] } | SearchGroup[]>('/search', { query: { q, module }, signal })
  const groups = Array.isArray(res) ? res : (res.data ?? [])
  return groups.map((g) => {
    const path = orgPath(slug.value, `/${g.route}`)
    return { ...g, route: path, items: g.items.map((it) => ({ ...it, to: searchResultTo(router, path, it) })) }
  })
}

/* ---- bell (prototype top-bar bell): the six newest notifications, then See all notifications */
const bell = computed<MenuItem[]>(() => {
  const list = notifs.items
  const all: MenuItem = { id: '__all', label: t('notifications.bell.all'), icon: 'Bell' }
  return list.length ? [...list.map((n) => ({ id: n.uuid, label: n.title, icon: n.icon ?? (n.read_at ? 'Bell' : 'BellDot') })), { separator: true }, all] : [all]
})
async function onNotification(item: MenuItem) {
  if (item.id === '__all') return router.push(orgPath(slug.value, '/notifications'))
  const n = notifs.items.find((x) => x.uuid === item.id)
  if (!n) return
  if (!n.read_at) void notifs.markRead(n.uuid)
  const href = rowHref(slug.value, n)
  if (href) await router.push(href)
}

/* ---- user menu (prototype line 1352) */
const draftCount = ref(0)
async function loadDrafts() {
  try {
    draftCount.value = (await defaultDraftsClient().mine()).length
  } catch {
    draftCount.value = 0
  }
}
// Its items have keys: other modules add items and hide these by key (extendModule('Shell', { userMenu })); an added
// item without `after` comes last, before Sign out. The languages hide together, as `language`.
const userItems = computed<MenuItem[]>(() => {
  const declared = shellPlace('userMenu', modules, viewer)
  const own = keyed(ownUserItems.value).filter((i) => !(declared.hide.includes('language') && (i.key.startsWith('lang:') || i.key === 'separator:language')))
  const added = declared.add.map((i) => ({ id: i.key, key: i.key, after: i.after, label: t(i.label), icon: i.icon }))
  return [...arrange(own, added, declared.hide, []), { separator: true }, { id: 'signOut', label: t('shell.userMenu.signOut'), icon: 'LogOut', destructive: true }].filter((i, n, all) => !('separator' in i && i.separator && (n === 0 || 'separator' in all[n - 1])))
})
const ownUserItems = computed<MenuItem[]>(() => [
  { id: 'profile', label: t('shell.userMenu.profile'), icon: 'UserRound' },
  ...(caps.securitySettings
    ? [
        { id: 'twoStep', label: auth.user?.has_two_factor ? t('shell.userMenu.twoFactorOn') : t('shell.userMenu.twoFactorOff'), icon: 'ShieldCheck' },
        { id: 'devices', label: t('shell.userMenu.devices'), icon: 'MonitorSmartphone' },
      ]
    : []),
  ...(caps.notifications ? [{ id: 'notifications', label: t('shell.userMenu.notifications'), icon: 'BellRing' }] : []),
  { id: 'drafts', label: draftCount.value ? t('shell.userMenu.draftsN', { n: draftCount.value }) : t('shell.userMenu.drafts'), icon: 'FilePen' },
  // My exports and reports, for whoever may run reports.
  ...(auth.can('Reports.list') ? [{ id: 'jobs', label: t('shell.userMenu.jobs'), icon: 'FileDown' }] : []),
  // the user's API keys
  ...(auth.feature('api_keys') && auth.can('ApiKeys.list') ? [{ id: 'apiKeys', label: t('shell.userMenu.apiKeys'), icon: 'KeyRound' }] : []),
  // the product's languages, each in its own words, when it has more than one: the user's choice, kept on their profile
  ...(languages.length > 1
    ? [{ id: 'separator:language', separator: true }, ...languages.map((l) => ({ id: `lang:${l.code}`, label: t('shell.userMenu.language', { name: l.name }), icon: 'Languages', checked: locale.value === l.code }))]
    : []),
])
async function chooseLanguage(code: string) {
  setLanguage(code, { keep: true })
  try {
    await api('/profile/language', { method: 'PUT', quiet: true, body: { language: code } })
  } catch {
    /* kept in this browser; the profile learns it the next time it is chosen */
  }
  void menus.load() // the menu's words come from the API
}

async function onUser(item: MenuItem) {
  if (String(item.id).startsWith('lang:')) {
    await chooseLanguage(String(item.id).slice(5))
  } else if (runDeclared('userMenu', item.id)) {
    return
  } else if (item.id === 'profile') {
    await router.push(orgPath(slug.value, '/profile'))
  } else if (item.id === 'twoStep' || item.id === 'devices') {
    await router.push({ path: orgPath(slug.value, '/profile'), hash: item.id === 'twoStep' ? '#two-step' : '#devices' })
  } else if (item.id === 'notifications') {
    openMySettings()
  } else if (item.id === 'drafts') {
    const h = openModal(MyDraftsSheet, { organization: org.value.name, onResume: () => soon(t('shell.userMenu.drafts')) })
    void h.result.then(loadDrafts)
  } else if (item.id === 'jobs') {
    await router.push(orgPath(slug.value, '/my-jobs'))
  } else if (item.id === 'apiKeys') {
    await router.push(orgPath(slug.value, '/api-keys'))
  } else if (item.id === 'signOut') {
    closeAll()
    await auth.logout()
    menus.clear()
    notifs.clear()
    await router.replace({ name: 'login' })
    toast(t('shell.signedOut'), '', 'LogOut')
  } else if (item.label) soon(item.label)
}

/* ---- personal channel switches: GET /my-notification-settings seeds the sheet, every flip is a PUT */
function openMySettings() {
  const state = myChannelSettings(auth.user, () => toast(t('notifications.failed'), { tone: 'danger', icon: 'CircleAlert' }))
  openModal(NotificationSettingsSheet, state)
  void state.load()
}

/* ---- switching organization (prototype switchOrg): curtain, enter, same page if permitted, else the dashboard */
const switching = ref(false)
async function switchTo(target: string, created?: string) {
  if (switching.value || target === slug.value) return
  switching.value = true
  const from = { slug: slug.value, segment: segment.value }
  closeAll()
  await closeCurtain()
  try {
    await orgs.enter(target)
    await Promise.all([auth.loadProfile(), menus.load()])
    const same = from.segment && menus.access(from.segment).kind === 'ok'
    await router.push(orgPath(target, same ? `/${from.segment}` : '/'))
    const to = orgs.orgs.find((o) => o.slug === target)
    if (created) toast(t('newOrg.created', { name: created }), t('newOrg.createdBody'), 'Building2')
    else if (to) toast(t('shell.switched', { org: to.name }), t(`shell.switchedBody.${to.role}`), 'ArrowLeftRight')
  } catch {
    // Back to the organization we were in: its permissions and menus again.
    orgs.setCurrent(from.slug)
    await Promise.all([auth.loadProfile().catch(() => undefined), menus.load().catch(() => undefined)])
    toast(t('shell.switchFailed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    switching.value = false
    void openCurtain()
  }
}

/* ---- new organization (prototype NewOrgDialog + createOrg) */
function openNewOrg() {
  const state = reactive({
    submitting: false,
    error: '',
    checkSlug: (s: string) => orgs.slugAvailable(s),
    onCreate: async (input: { name: string; slug: string; accent: string }) => {
      state.submitting = true
      state.error = ''
      try {
        const created = await orgs.create(input)
        handle.close()
        await switchTo(created.slug, created.name)
      } catch (e) {
        if (!(e instanceof NotSavedYet)) state.error = e instanceof ApiError && e.status === 422 ? (e.errors.slug?.[0] ?? e.message) : t('newOrg.failed')
      } finally {
        state.submitting = false
      }
    },
  })
  const handle = openModal(NewOrgDialog, state)
}

/* ---- view as (prototype ViewAsDialog, startViewAs / exitViewAs) */
type ViewAsUserRow = { uuid: string; name: string; role_label: string | null; primary_location: { uuid: string; name: string } | null; locations: { uuid: string; name: string }[] }
type ViewAsOptions = { main_roles?: { key: string; name: string }[]; custom_roles: { uuid: string; name: string }[]; locations: { uuid: string; name: string; depth: number }[] }
const viewAsData = async <T,>(path: string, query: Record<string, unknown>, signal: AbortSignal) => (await api<{ data: T }>(path, { query, signal })).data
const loaders: ViewAsLoaders = {
  users: async (q, signal) => {
    const rows = await viewAsData<ViewAsUserRow[]>('/view-as/users', { search: q, limit: 20 }, signal)
    return rows.map(
      (r): ViewAsUser => ({
        uuid: r.uuid,
        name: r.name,
        sub: [r.role_label, r.primary_location?.name].filter(Boolean).join(' · '),
        locations: r.locations.map((l) => ({ value: l.uuid, label: l.name + (l.uuid === r.primary_location?.uuid ? ` (${t('viewAs.dialog.primary')})` : '') })),
      }),
    )
  },
  roles: async (signal) => (await viewAsData<ViewAsOptions>('/view-as/options', {}, signal)).custom_roles.map((r) => ({ value: r.uuid, label: r.name })),
  mainRoles: async (signal) => ((await viewAsData<ViewAsOptions>('/view-as/options', {}, signal)).main_roles ?? []).map((r) => ({ value: r.key, label: r.name })),
  locations: async (signal) => (await viewAsData<ViewAsOptions>('/view-as/options', {}, signal)).locations.map((l) => ({ value: l.uuid, label: l.name, depth: l.depth })),
  preview: (params, signal) => viewAsStore.preview(params, signal),
}

function openViewAs() {
  const state = reactive({
    loaders,
    starting: false,
    error: '',
    onStart: async (input: ViewAsStart) => {
      state.starting = true
      state.error = ''
      await closeCurtain()
      try {
        const current = await viewAsStore.start(input, route.fullPath)
        handle.close()
        // View as opens on the Forms list; a role preview opens on the Dashboard (prototype).
        await router.push(orgPath(slug.value, '/'))
        if (current.mode === 'role') toast(t('viewAs.toast.previewing', { name: current.name }), t('viewAs.toast.previewBody'), 'ScanEye')
        else toast(t('viewAs.viewing', { name: current.name }), t('viewAs.toast.viewingBody'), 'Eye')
      } catch (e) {
        if (!(e instanceof NotSavedYet)) state.error = t('viewAs.dialog.failed')
      } finally {
        state.starting = false
        void openCurtain()
      }
    },
  })
  const handle = openModal(ViewAsDialog, state)
}

async function exitViewAs() {
  if (viewAsStore.busy) return
  await closeCurtain()
  try {
    const back = await viewAsStore.exit()
    await router.push(back && back.startsWith(`/${slug.value}`) ? back : orgPath(slug.value, '/'))
    toast(t('viewAs.toast.exited'), '', 'EyeOff')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('viewAs.toast.exitFailed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    void openCurtain()
  }
}

/* ---- loading: the bell and the drafts count follow the organization; the bell polls every 60 seconds and reloads
 * after every write that may raise an alert */
const recent = ref<RecentLink[]>([])
async function loadRecent() {
  const at = pageKey.value
  const found = await collectRecent(auth.can)
  if (at === pageKey.value) recent.value = found // not another organization's, answered late
}
function openRecent(item: { id: string | number }) {
  const link = recent.value.find((x) => x.id === item.id)
  if (link) navigate(link.to)
}
function loadAround() {
  void loadRecent()
  if (caps.notifications) void notifs.load().catch(() => undefined)
  void loadDrafts()
}
let poll: ReturnType<typeof setInterval> | null = null
onMounted(() => {
  loadAround()
  if (!caps.notifications) return
  poll = setInterval(() => void notifs.load().catch(() => undefined), 60_000)
  apiHooks.onWrite = (path) => {
    if (!/^\/(my-notification|notifications\/|drafts)/.test(path)) notifs.refreshSoon()
  }
})
onBeforeUnmount(() => {
  if (poll) clearInterval(poll)
  apiHooks.onWrite = null
})
watch(pageKey, () => {
  recent.value = []
  loadAround()
})

const retrying = ref(false)
async function retry() {
  retrying.value = true
  await Promise.all([auth.loadProfile().catch(() => undefined), menus.load().catch(() => menus.clear())])
  retrying.value = false
}
// the organization that could not load for want of a connection loads again when it is back.
watch(
  () => connection.lost,
  (lost) => {
    if (!lost && !menus.loaded) void retry()
  },
)
</script>

<template>
  <AppShell
    :menus="menus.nodes"
    :org="org"
    :orgs="orgs.switcherOrgs"
    :recent="recent"
    :footer="footer"
    :title="title"
    :current-route="sidebarCurrent"
    :user-name="userName"
    :user-initials="initials"
    :user-items="userItems"
    :notifications="caps.notifications ? bell : null"
    :unread="notifs.unread"
    :view-as="banner"
    :acting-as="auth.actingAs"
    :can-view-as="caps.viewAs && auth.can('Users.impersonate')"
    :can-create-org="caps.createOrganizations && !auth.viewAs"
    :search-fetcher="searchFetcher"
    :search-scope="caps.search ? undefined : null"
    @navigate="navigate"
    @switch-org="switchTo($event.slug)"
    @create-org="openNewOrg"
    @open-recent="openRecent"
    @footer="onFooter"
    @view-as="openViewAs"
    @exit-view-as="exitViewAs"
    @notification="onNotification"
    @user="onUser"
  >
    <template #header-actions><component :is="h.component" v-for="h in headerItems" :key="h.key" /><HowDoI :route="helpScreen" :lang="helpLang" @open="openHelpArticle" @all="onFooter({ id: 'help', label: '', icon: 'LifeBuoy' })" /></template>
    <!-- a page (or the organization) that never got an answer waits for the connection; one that did keeps its
         figures under a note -->
    <ConnectionNotice v-if="connection.lost && (!menus.loaded || connection.pageFailed)" variant="page" />
    <div v-else-if="!menus.loaded" class="mx-auto grid max-w-md justify-items-start gap-3 rounded-xl border bg-card p-4 text-sm shadow-sm" role="alert">
      <p class="flex items-center gap-2 text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('shell.loadFailed') }}</p>
      <Button variant="outline" size="sm" :disabled="retrying" @click="retry"><Icon name="RotateCw" :size="13" />{{ t('shell.retry') }}</Button>
    </div>
    <template v-else>
      <ConnectionNotice v-if="connection.lost" variant="banner" class="mb-3" />
      <PageVeil><RouterView :key="`${pageKey}:${connection.reloads}`" /></PageVeil>
    </template>
  </AppShell>
</template>
