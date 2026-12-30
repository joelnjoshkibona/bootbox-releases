<script setup lang="ts">
import { accentChip } from '@/components/app/accent-swatches'
import { OrgSwitcher, type Org } from '@/components/app/org-switcher'
import { Icon } from '@/components/ui/icon'
import { Tooltip } from '@/components/ui/tooltip'
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { animOf, findLeaf, groupsOf, isActive, isParent, labelOf, leafVisible, leaves, modeOf, parentOf, visibleMenus, type MenuNode } from '@/components/app/sidebar/menu'
import { NAV } from '@/components/app/sidebar/navState'
import SidebarItem from '@/components/app/sidebar/SidebarItem.vue'

/*
 * Sidebar contents shared by the rail, the expanded sidebar and the phone sheet (prototype
 * SideNav). Database-driven: `menus` is the tree from GET /menus/list; a parent shows when any
 * child shows. Display modes dropdown (accordion) / panel (push) / section, each with its
 * animation unless the menu overrides it. Presentational: it emits, the shell routes.
 */
export interface RecentItem {
  id: string | number
  title: string
  /** Accent (a preset key or a #rrggbb) for the dot. */
  accent?: string
}
export interface FooterItem {
  id: string
  label: string
  icon: string
  route?: string
}

const props = withDefaults(
  defineProps<{
    menus: MenuNode[]
    collapsed?: boolean
    /** Current route path; drives the active row and the open dropdown. */
    currentRoute?: string
    /** When given, leaves are filtered by permission too (the server already scopes /menus/list). */
    permissions?: string[]
    org: Org
    orgs?: Org[]
    recent?: RecentItem[]
    footer?: FooterItem[]
    /** false hides Create organization in the switcher (View as is read-only). */
    canCreateOrg?: boolean
  }>(),
  { orgs: () => [], recent: () => [], footer: () => [], canCreateOrg: true },
)
const emit = defineEmits<{ navigate: [route: string]; 'switch-org': [org: Org]; 'create-org': []; 'open-recent': [item: RecentItem]; footer: [item: FooterItem] }>()
const { t } = useI18n()

const shown = computed(() => visibleMenus(props.menus, props.permissions))
const visLeaves = (m: MenuNode) => (m.children ?? []).filter((l) => leafVisible(l, props.permissions))
const active = (m: MenuNode) => isActive(m, props.currentRoute)
// a page can have an entry under another one's address (/partners/new beside /partners): only its own is marked, not both
const opened = computed(() => findLeaf([...shown.value, ...props.footer], props.currentRoute)?.route)
const here = (route?: string | null) => !!route && route === opened.value

function go(route?: string | null) {
  NAV.flyout = null
  if (route) emit('navigate', route)
}
function toggle(m: MenuNode) {
  if (modeOf(m) === 'panel') {
    NAV.dir = 'push'
    NAV.q = ''
    NAV.panel = m.id
    return
  }
  NAV.open = NAV.open === m.id ? null : m.id // always accordion
}
function back() {
  NAV.dir = 'pop'
  NAV.panel = null
}

// Navigating opens the dropdown that holds the new page, and so does a page opened by link or reload, once the menus are
// in (a reload used to leave every dropdown closed with only its parent in bold, so the page's own entry was
// nowhere to be seen). A panel group (System) stays a marked parent: opening it would replace the whole sidebar.
const openParent = (r: string | null | undefined) => {
  const p = parentOf(props.menus, r)
  if (p && modeOf(p) === 'dropdown') NAV.open = p.id
}
watch(() => props.currentRoute, openParent)
watch(
  () => props.menus.length > 0,
  (ready) => ready && NAV.open === null && openParent(props.currentRoute),
  { immediate: true },
)
watch(
  () => NAV.panel,
  (v, o) => {
    if (o != null) NAV.lastPanel = o
    if (v != null) NAV.lastPanel = v
  },
)
watch(
  () => props.collapsed,
  () => (NAV.flyout = null),
)

const panelMenu = computed(() => shown.value.find((m) => m.id === NAV.panel))
const panelGroups = computed(() => {
  const m = panelMenu.value
  if (!m) return []
  const q = NAV.q.trim().toLowerCase()
  return groupsOf(m, visLeaves(m).filter((i) => !q || labelOf(i).toLowerCase().includes(q)))
})
const viewName = computed(() => {
  const m = panelMenu.value ?? shown.value.find((x) => x.id === NAV.lastPanel)
  const a = m ? animOf(m) : 'slide'
  return a === 'none' ? 'nav-none' : a === 'fade' ? 'nav-fade' : `nav-${NAV.dir}`
})

/* height animation hooks for dropdowns (expand + stagger) */
function expandEnter(el: HTMLElement, done: () => void) {
  el.style.height = '0px'
  el.style.overflow = 'hidden'
  requestAnimationFrame(() => {
    el.style.transition = 'height 240ms cubic-bezier(.2,.8,.2,1)'
    el.style.height = `${el.scrollHeight}px`
  })
  setTimeout(() => {
    el.style.height = ''
    el.style.overflow = ''
    el.style.transition = ''
    done()
  }, 260)
}
function expandLeave(el: HTMLElement, done: () => void) {
  el.style.height = `${el.scrollHeight}px`
  el.style.overflow = 'hidden'
  requestAnimationFrame(() => {
    el.style.transition = 'height 200ms cubic-bezier(.4,0,.2,1)'
    el.style.height = '0px'
  })
  setTimeout(done, 210)
}
function ddEnter(m: MenuNode, el: Element, done: () => void) {
  const a = animOf(m)
  if (a === 'stagger') expandEnter(el as HTMLElement, done)
  else if (a === 'fade') setTimeout(done, 170)
  else done()
}
function ddLeave(m: MenuNode, el: Element, done: () => void) {
  const a = animOf(m)
  if (a === 'stagger') expandLeave(el as HTMLElement, done)
  else if (a === 'fade') setTimeout(done, 170)
  else done()
}

// A list taller than the sidebar scrolls on its own above the pinned footer; while more sits below, its bottom edge fades
// (2026-11-25 review: on a 768px-tall laptop, Configuration was below the fold with nothing to say so).
const mainEl = ref<HTMLElement | null>(null)
const below = ref(false)
const measure = () => {
  const el = mainEl.value
  below.value = !!el && el.scrollTop + el.clientHeight < el.scrollHeight - 2
}
let ro: ResizeObserver | null = null
watch(mainEl, (el, old) => {
  ro?.disconnect()
  old?.removeEventListener('scroll', measure)
  if (!el) return (below.value = false)
  el.addEventListener('scroll', measure, { passive: true })
  if (typeof ResizeObserver !== 'undefined') {
    ro = new ResizeObserver(measure)
    ro.observe(el)
    for (const c of Array.from(el.children)) ro.observe(c)
  }
  measure()
})
// a dropdown opening or closing changes the list's height after its animation
watch(() => [NAV.open, shown.value.length], () => nextTick(() => setTimeout(measure, 280)))
onBeforeUnmount(() => {
  ro?.disconnect()
  mainEl.value?.removeEventListener('scroll', measure)
})

const flyGroups = (m: MenuNode) => groupsOf(m, visLeaves(m))
const setFlyout = (m: MenuNode, open: boolean) => (NAV.flyout = open ? m.id : NAV.flyout === m.id ? null : NAV.flyout)
const accentStyle = (value?: string | null) => accentChip(value)
</script>

<template>
  <div class="flex h-full flex-col p-2">
    <div class="mb-2"><OrgSwitcher :collapsed="collapsed" :org="org" :orgs="orgs" :can-create="canCreateOrg" @switch="emit('switch-org', $event)" @create="emit('create-org')" /></div>

    <!-- RAIL (collapsed): icons + flyouts -->
    <nav v-if="collapsed" class="grid gap-1" :aria-label="t('sidebar.main')">
      <template v-for="m in shown" :key="m.id">
        <Tooltip v-if="!isParent(m)" :content="labelOf(m)" side="right">
          <button type="button" :aria-label="labelOf(m)" :aria-current="active(m) ? 'page' : undefined" :class="['grid h-9 w-full place-items-center rounded-md', active(m) ? 'bg-accent text-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground']" @click="go(m.route)"><Icon :name="m.icon ?? 'Circle'" :size="18" /></button>
        </Tooltip>
        <PopoverRoot v-else :open="NAV.flyout === m.id" @update:open="setFlyout(m, $event)">
          <PopoverTrigger as-child>
            <button type="button" :aria-label="labelOf(m)" :class="['relative grid h-9 w-full place-items-center rounded-md', active(m) || NAV.flyout === m.id ? 'bg-accent text-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground']"><Icon :name="m.icon ?? 'Circle'" :size="18" /><span class="absolute bottom-1 right-1 h-1 w-1 rounded-full bg-muted-foreground/60"></span></button>
          </PopoverTrigger>
          <PopoverPortal>
            <Transition name="nav-fly">
              <PopoverContent v-if="NAV.flyout === m.id" force-mount side="right" align="start" :side-offset="8" :collision-padding="8" role="menu" class="z-[96] w-60 rounded-lg border bg-popover p-1.5 text-popover-foreground shadow-xl">
                <p class="px-2 pb-1 pt-1 text-xs font-semibold">{{ labelOf(m) }}</p>
                <template v-for="(g, gi) in flyGroups(m)" :key="g.label + gi">
                  <p v-if="g.label" class="px-2 pb-0.5 pt-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ g.label }}</p>
                  <button v-for="it in g.items" :key="it.id" type="button" role="menuitem" :class="['flex h-8 w-full items-center gap-2.5 rounded-md px-2 text-sm', here(it.route) ? 'bg-accent font-medium' : 'hover:bg-accent']" @click="go(it.route)"><Icon :name="it.icon ?? 'Circle'" :size="15" class="text-muted-foreground" />{{ labelOf(it) }}</button>
                </template>
              </PopoverContent>
            </Transition>
          </PopoverPortal>
        </PopoverRoot>
      </template>
    </nav>

    <!-- EXPANDED: main list <-> panel -->
    <div v-else class="relative min-h-0 flex-1 overflow-hidden">
      <Transition :name="viewName">
        <!-- PANEL VIEW -->
        <div v-if="panelMenu" key="panel" class="absolute inset-0 flex flex-col overflow-y-auto">
          <button type="button" class="flex h-9 items-center gap-2 rounded-md px-2 text-sm text-muted-foreground hover:bg-accent hover:text-foreground" @click="back"><Icon name="ArrowLeft" :size="16" />{{ t('sidebar.mainMenu') }}</button>
          <div class="flex items-center gap-2.5 px-2.5 pb-2 pt-3"><span class="grid h-8 w-8 place-items-center rounded-md bg-primary/10 text-primary"><Icon :name="panelMenu.icon ?? 'Circle'" :size="16" /></span><p class="font-semibold">{{ labelOf(panelMenu) }}</p></div>
          <div v-if="leaves(panelMenu).length > 4" class="relative mx-0.5 mb-2"><Icon name="Search" :size="13" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground" /><input v-model="NAV.q" :placeholder="t('sidebar.searchPanel', { name: labelOf(panelMenu).toLowerCase() })" :aria-label="t('sidebar.searchPanel', { name: labelOf(panelMenu).toLowerCase() })" class="h-8 w-full rounded-md border border-input bg-transparent pl-8 pr-2 text-sm outline-none focus:ring-1 focus:ring-ring" /></div>
          <template v-for="(g, gi) in panelGroups" :key="g.label + gi">
            <p v-if="g.label" class="px-2.5 pb-1 pt-3 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ g.label }}</p>
            <SidebarItem v-for="(it, i) in g.items" :key="it.id" variant="panel" :icon="it.icon ?? undefined" :label="labelOf(it)" :active="here(it.route)" :badge="it.badge" :delay="60 + (gi * 3 + i) * 30" @click="go(it.route)" />
          </template>
          <p v-if="!panelGroups.length" class="px-2.5 py-4 text-sm text-muted-foreground">{{ t('sidebar.noMatch', { q: NAV.q }) }}</p>
        </div>

        <!-- MAIN VIEW -->
        <div v-else key="main" ref="mainEl" :class="['absolute inset-0 flex flex-col overflow-y-auto', below && 'nav-more-below']" data-testid="sidenav-main">
          <template v-for="m in shown" :key="m.id">
            <!-- link -->
            <SidebarItem v-if="!isParent(m)" :icon="m.icon ?? undefined" :label="labelOf(m)" :active="active(m)" :count="m.count" @click="go(m.route)" />
            <!-- section: always open, header only -->
            <template v-else-if="modeOf(m) === 'section'">
              <p class="px-2.5 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ labelOf(m) }}</p>
              <SidebarItem v-for="it in visLeaves(m)" :key="it.id" variant="section" :icon="it.icon ?? undefined" :label="labelOf(it)" :active="here(it.route)" @click="go(it.route)" />
            </template>
            <!-- dropdown / panel trigger -->
            <template v-else>
              <SidebarItem :variant="modeOf(m) === 'panel' ? 'push' : 'dropdown'" :icon="m.icon ?? undefined" :label="labelOf(m)" :active="active(m)" :expanded="NAV.open === m.id" :animated="animOf(m) !== 'none'" @click="toggle(m)" />
              <Transition v-if="modeOf(m) === 'dropdown'" :css="animOf(m) === 'fade'" name="nav-dd-fade" @enter="(el, done) => ddEnter(m, el, done)" @leave="(el, done) => ddLeave(m, el, done)">
                <div v-if="NAV.open === m.id" class="ml-[18px] border-l pl-2" :class="animOf(m) === 'stagger' ? 'dd-stagger' : ''">
                  <SidebarItem v-for="(it, i) in visLeaves(m)" :key="it.id" variant="sub" :icon="it.icon ?? undefined" :label="labelOf(it)" :active="here(it.route)" :count="it.count" :delay="i * 40" @click="go(it.route)" />
                </div>
              </Transition>
            </template>
          </template>
          <template v-if="recent.length">
            <p class="mt-5 px-2.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ t('sidebar.recent') }}</p>
            <button v-for="f in recent" :key="f.id" type="button" class="flex h-8 shrink-0 items-center gap-2.5 rounded-md px-2.5 text-sm text-muted-foreground hover:bg-accent hover:text-foreground" @click="emit('open-recent', f)">
              <span class="form-theme h-2 w-2 shrink-0 rounded-full bg-fa" :style="accentStyle(f.accent)"></span><span class="truncate">{{ f.title }}</span>
            </button>
          </template>
        </div>
      </Transition>
    </div>

    <div v-if="footer.length" :class="collapsed ? 'mt-auto' : 'mt-1 border-t pt-1'">
      <template v-for="f in footer" :key="f.id">
        <Tooltip v-if="collapsed" :content="f.label" side="right">
          <button type="button" :aria-label="f.label" :class="['grid h-9 w-full place-items-center rounded-md', here(f.route) ? 'bg-accent text-foreground' : 'text-muted-foreground hover:bg-accent']" @click="f.route ? go(f.route) : emit('footer', f)"><Icon :name="f.icon" :size="18" /></button>
        </Tooltip>
        <SidebarItem v-else variant="footer" :icon="f.icon" :label="f.label" :active="here(f.route)" @click="f.route ? go(f.route) : emit('footer', f)" />
      </template>
    </div>
  </div>
</template>
