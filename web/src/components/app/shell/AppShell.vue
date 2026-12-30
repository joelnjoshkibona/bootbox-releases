<script setup lang="ts">
import { BrandMark } from '@/components/app/brand'
import { HeaderSearch, type SearchFetcher, type SearchScope } from '@/components/app/header-search'
import type { Org } from '@/components/app/org-switcher'
import { SideNav, type FooterItem, type MenuNode, type RecentItem } from '@/components/app/sidebar'
import { ViewAsBanner, ActingAsBanner, type ActingAs, type ViewAs } from '@/components/app/view-as'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { Sheet } from '@/components/ui/sheet'
import { Tooltip } from '@/components/ui/tooltip'
import { productSubtitle } from '@/app/product'
import { useTheme, type ThemePreference } from '@/app/composables/useTheme'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

/*
 * The app frame (prototype ShellView): persistent sidebar on lg+ (240px, 64px rail), a left
 * sheet on smaller screens, the sticky top bar (hamburger with "Menu" under it, page title,
 * contextual search, header buttons, account menu) and the main area on the canvas ground.
 * Presentational: everything comes in as props and goes out as events; the page curtain
 * and the shell dialogs (new organization, view as…) live outside it (#overlays slot).
 */
const props = withDefaults(
  defineProps<{
    menus: MenuNode[]
    permissions?: string[]
    /** Defaults to the current route path. */
    currentRoute?: string
    org: Org
    orgs?: Org[]
    recent?: RecentItem[]
    footer?: FooterItem[]
    title?: string
    userName?: string
    userInitials?: string
    userItems?: MenuItem[]
    /** Notification menu items; the bell hides when null. */
    notifications?: MenuItem[] | null
    unread?: number
    viewAs?: ViewAs | null
    /** whom the user acts as now (a banner each). */
    actingAs?: ActingAs[]
    canViewAs?: boolean
    /** false hides Create organization in the switcher (View as is read-only). */
    canCreateOrg?: boolean
    /** Overrides route.meta.search; no scope hides the search box. */
    searchScope?: SearchScope | null
    searchFetcher?: SearchFetcher
    /** v-model:collapsed (rail). */
    collapsed?: boolean
  }>(),
  { orgs: () => [], recent: () => [], footer: () => [], userItems: () => [], notifications: null, unread: 0, collapsed: false, searchScope: undefined, canCreateOrg: true },
)
const emit = defineEmits<{
  navigate: [route: string]
  'switch-org': [org: Org]
  'create-org': []
  'open-recent': [item: RecentItem]
  footer: [item: FooterItem]
  'view-as': []
  'exit-view-as': []
  notification: [item: MenuItem]
  user: [item: MenuItem]
  'update:collapsed': [value: boolean]
}>()
const { t, locale } = useI18n()
const subtitle = computed(() => productSubtitle(locale.value))
const route = useRoute()
const { preference, setTheme } = useTheme()

const current = computed(() => props.currentRoute ?? route.path)
const scope = computed<SearchScope | null>(() => (props.searchScope !== undefined ? props.searchScope : ((route.meta.search as SearchScope | undefined) ?? null)))

const rail = ref(props.collapsed)
watch(
  () => props.collapsed,
  (v) => (rail.value = v),
)
const menuSheet = ref(false)
const mSearch = ref(false)
watch(current, () => {
  mSearch.value = false
  menuSheet.value = false
})

function toggleMenu() {
  if (window.matchMedia('(min-width: 1024px)').matches) {
    rail.value = !rail.value
    emit('update:collapsed', rail.value)
  } else menuSheet.value = true
}
function onNavigate(r: string) {
  menuSheet.value = false
  emit('navigate', r)
}
function onSwitch(o: Org) {
  menuSheet.value = false
  emit('switch-org', o)
}
function onCreate() {
  menuSheet.value = false
  emit('create-org')
}

const themeIcon = computed(() => (preference.value === 'dark' ? 'Moon' : preference.value === 'light' ? 'Sun' : 'Laptop'))
/* A quiet header on a phone, where room is short: it keeps the menu, the title, search and the avatar; the bell, View as and the theme live in the avatar's menu. */
const phoneItems = computed<MenuItem[]>(() => [
  ...(props.notifications ? [{ id: '__notifs', label: props.unread ? t('shell.notificationsMenu', { n: props.unread }) : t('shell.notifications'), icon: 'Bell' }] : []),
  ...(props.canViewAs && !props.viewAs ? [{ id: '__viewas', label: t('shell.viewAs'), icon: 'Eye' }] : []),
  { separator: true },
  ...themeItems.value.map((i) => ({ ...i, id: `__theme-${i.id}`, label: t('shell.theme.item', { name: i.label }) })),
  { separator: true },
  ...props.userItems,
])
function onPhoneUser(item: MenuItem) {
  const id = String(item.id)
  if (id === '__notifs') emit('notification', { id: '__all' } as MenuItem)
  else if (id === '__viewas') emit('view-as')
  else if (id.startsWith('__theme-')) setTheme(id.slice(8) as ThemePreference)
  else emit('user', item)
}
const themeItems = computed<MenuItem[]>(() => (['light', 'dark', 'system'] as const).map((id) => ({ id, label: t(`shell.theme.${id}`), icon: { light: 'Sun', dark: 'Moon', system: 'Laptop' }[id], checked: preference.value === id })))

// Alt+1…9 switches organization (handled here once; the switcher can be mounted twice).
const onKey = (e: KeyboardEvent) => {
  if (!e.altKey || !/^Digit[1-9]$/.test(e.code)) return
  const o = props.orgs[Number(e.code.slice(5)) - 1]
  if (!o) return
  e.preventDefault()
  emit('switch-org', o)
}
onMounted(() => document.addEventListener('keydown', onKey))
onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
</script>

<template>
  <div class="flex min-h-screen">
    <!-- desktop sidebar -->
    <aside :class="['sticky top-0 hidden h-screen shrink-0 border-r bg-background transition-[width] duration-200 lg:block', rail ? 'w-16' : 'w-60']" :aria-label="t('shell.mainNav')">
      <div class="flex h-14 items-center gap-2 border-b px-4"><span class="grid h-7 w-7 shrink-0 place-items-center rounded-md bg-primary text-primary-foreground"><BrandMark :size="14" /></span><span v-if="!rail" class="min-w-0"><span class="block truncate font-semibold leading-5 tracking-tight">{{ t('shell.brand') }}</span><span v-if="subtitle" data-testid="brand-subtitle" class="block truncate text-[11px] leading-4 text-muted-foreground" :title="subtitle">{{ subtitle }}</span></span></div>
      <div class="h-[calc(100vh-3.5rem)]"><SideNav :menus="menus" :permissions="permissions" :collapsed="rail" :current-route="current" :org="org" :orgs="orgs" :recent="recent" :footer="footer" :can-create-org="canCreateOrg" @navigate="onNavigate" @switch-org="onSwitch" @create-org="onCreate" @open-recent="emit('open-recent', $event)" @footer="emit('footer', $event)" /></div>
    </aside>
    <!-- phone / tablet sidebar -->
    <Sheet v-model:open="menuSheet" side="left" :title="t('shell.menu')" class="max-w-[300px] sm:max-w-[300px]">
      <div class="flex h-14 items-center gap-2 border-b px-4"><span class="grid h-7 w-7 shrink-0 place-items-center rounded-md bg-primary text-primary-foreground"><BrandMark :size="14" /></span><span class="min-w-0"><span class="block truncate font-semibold leading-5">{{ t('shell.brand') }}</span><span v-if="subtitle" data-testid="brand-subtitle" class="block truncate text-[11px] leading-4 text-muted-foreground" :title="subtitle">{{ subtitle }}</span></span></div>
      <div class="flex-1 overflow-auto"><SideNav :menus="menus" :permissions="permissions" :current-route="current" :org="org" :orgs="orgs" :recent="recent" :footer="footer" :can-create-org="canCreateOrg" @navigate="onNavigate" @switch-org="onSwitch" @create-org="onCreate" @open-recent="menuSheet = false; emit('open-recent', $event)" @footer="emit('footer', $event)" /></div>
    </Sheet>

    <div class="flex min-w-0 flex-1 flex-col">
      <ViewAsBanner :view-as="viewAs" @exit="emit('exit-view-as')" />
      <ActingAsBanner :acting-as="actingAs" />
      <!-- in the app the page runs under the status bar; the header pads itself by the safe area and stays at the top. -->
      <header class="sticky top-0 z-30 flex items-center gap-2 border-b bg-background/95 px-2 backdrop-blur sm:px-3" style="padding-top: env(safe-area-inset-top, 0px); height: calc(3.5rem + env(safe-area-inset-top, 0px))">
        <button type="button" class="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-md text-foreground hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-expanded="!rail" :aria-label="t('shell.menu')" @click="toggleMenu">
          <Icon name="Menu" :size="20" /><span class="mt-0.5 text-[10px] font-medium leading-none text-muted-foreground">{{ t('shell.menu') }}</span>
        </button>
        <h1 class="min-w-0 truncate text-sm font-semibold sm:text-base">{{ title }}</h1>
        <div v-if="scope" class="ml-auto hidden w-full max-w-sm md:block"><HeaderSearch :key="current" :scope="scope" :fetcher="searchFetcher" @open-phone="mSearch = true" /></div>
        <div v-if="mSearch && scope" class="absolute inset-x-0 bottom-0 z-10 flex items-center bg-background px-2 md:hidden" style="top: env(safe-area-inset-top, 0px)"><HeaderSearch :key="`m${current}`" phone :scope="scope" :fetcher="searchFetcher" @close="mSearch = false" /></div>
        <!-- The search box takes the free space when there is one; without it (no scope, or a backend with no search) the actions keep to the right. -->
        <div class="ml-auto flex items-center gap-1" :class="scope && 'md:ml-2'" data-testid="header-actions">
          <Button v-if="scope" variant="ghost" size="icon" class="md:hidden" :aria-label="t('shell.search')" @click="mSearch = true"><Icon name="Search" /></Button>
          <slot name="header-actions" />
          <div class="hidden items-center gap-1 sm:flex">
            <Tooltip v-if="canViewAs && !viewAs" :content="t('shell.viewAsTip')" side="bottom"><Button variant="ghost" size="icon" :aria-label="t('shell.viewAs')" @click="emit('view-as')"><Icon name="Eye" /></Button></Tooltip>
            <Button v-if="viewAs" variant="outline" size="sm" class="h-8 border-warning/50 text-warning" :aria-label="t('shell.exitViewAria', { name: viewAs.name })" @click="emit('exit-view-as')"><Icon name="EyeOff" :size="14" /><span class="hidden sm:inline">{{ t('shell.exitView') }}</span></Button>
            <DropdownMenu :items="themeItems" :label="t('shell.theme.label')" @select="setTheme($event.id as ThemePreference)">
              <template #trigger><Button variant="ghost" size="icon" :aria-label="t('shell.theme.label')"><Icon :name="themeIcon" /></Button></template>
            </DropdownMenu>
            <DropdownMenu v-if="notifications" :items="notifications" :label="t('shell.notifications')" @select="emit('notification', $event)">
              <template #trigger><Button variant="ghost" size="icon" class="relative" :aria-label="t('shell.notificationsAria', { n: unread })"><Icon name="Bell" /><span v-if="unread" class="absolute right-0.5 top-0.5 grid h-4 min-w-[1rem] place-items-center rounded-full bg-destructive px-1 text-[10px] font-semibold leading-none text-destructive-foreground ring-2 ring-background tnum" data-testid="bell-count">{{ unread > 9 ? '9+' : unread }}</span></Button></template>
            </DropdownMenu>
          </div>
          <div class="sm:hidden">
            <DropdownMenu :items="phoneItems" :label="userName" @select="onPhoneUser">
              <template #trigger><button type="button" class="relative grid h-8 w-8 place-items-center rounded-full bg-primary/15 text-xs font-semibold text-primary ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-label="t('shell.account')">{{ userInitials }}<span v-if="unread" class="absolute -right-0.5 -top-0.5 h-2.5 w-2.5 rounded-full bg-destructive ring-2 ring-background" aria-hidden="true" /></button></template>
            </DropdownMenu>
          </div>
          <div class="hidden sm:block">
            <DropdownMenu :items="userItems" :label="userName" @select="emit('user', $event)">
              <template #trigger><button type="button" class="grid h-8 w-8 place-items-center rounded-full bg-primary/15 text-xs font-semibold text-primary ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-label="t('shell.account')">{{ userInitials }}</button></template>
            </DropdownMenu>
          </div>
        </div>
      </header>
      <main class="flex-1 px-3 pb-24 pt-4 sm:px-5 lg:pb-10">
        <slot />
      </main>
    </div>
    <slot name="overlays" />
  </div>
</template>
