<script setup lang="ts">
import { openForm } from '@/app/forms'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { CoreModulePage, useExtraTabs, useTabQuery, type Crumb, type DetailsTab } from '@/components/app/module-page'
import { Skeleton } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import type { MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { ApiError } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import { locationActivityFetcher } from '@/modules/locations/pages/activity'
import { locationsApi, typeIcon, typeLabel, type LocationView } from '@/modules/locations/pages/lib'
import LocationDetails from '@/modules/locations/pages/LocationDetails.vue'
import LocationOverview from '@/modules/locations/pages/LocationOverview.vue'
import LocationUsers from '@/modules/locations/pages/LocationUsers.vue'
import { openRecordTab } from '@/components/app/record-dialog'

/*
 * /:org/locations/:uuid (prototype LocationPage): the core module details page. Tabs Overview, Details,
 * Users and History live in ?tab=; Edit switches to the Details tab in edit mode (inline, with drafts).
 * Also the page a record dialog draws: with `embedId` it shows only the open tab (`embedTab`); the dialog's
 * header has the name and the tabs, so the page tells it both (`meta`, `tabs`), and a location opened from inside it
 * opens in a dialog on top. Editing works there as on the page: Edit and Add child sit in the dialog's footer, Edit opens
 * the Details form in the dialog, and closing it while editing keeps the changes as a draft.
 */
const props = defineProps<{ uuid?: string; embedId?: string; embedTab?: string }>()
const emit = defineEmits<{ 'update:embedTab': [tab: string]; tabs: [tabs: DetailsTab[]]; meta: [meta: { title: string }] }>()

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const orgs = useOrgStore()

const slug = computed(() => orgs.slug ?? '')
const pathOf = (u: string) => orgPath(slug.value, `/locations/${u}`)
const embedded = computed(() => !!props.embedId)
const uuid = computed(() => props.uuid ?? props.embedId ?? String(route.params.uuid ?? ''))

const loc = ref<LocationView | null>(null)
const loading = ref(false)
const failed = ref<null | 403 | 404 | 0>(null)
const updatedAt = ref(Date.now())
let ctrl: AbortController | null = null

async function load(keep = true) {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  loading.value = true
  if (!keep) loc.value = null
  try {
    const res = await locationsApi.view(uuid.value, c.signal)
    if (c.signal.aborted) return
    loc.value = res
    failed.value = null
    updatedAt.value = Date.now()
  } catch (e) {
    if (c.signal.aborted) return
    failed.value = e instanceof ApiError && (e.status === 403 || e.status === 404) ? (e.status as 403 | 404) : 0
  } finally {
    if (ctrl === c) loading.value = false
  }
}
watch(uuid, () => void load(false), { immediate: true })
onBeforeUnmount(() => ctrl?.abort())

// The top bar names the record (prototype), not the menu; inside a record dialog the page underneath keeps its title.
usePageTitle(() => (embedded.value ? null : loc.value?.name))
watch(
  () => loc.value?.name,
  (name) => name && embedded.value && emit('meta', { title: name }),
  { immediate: true },
)

const canEdit = computed(() => !auth.viewAs && auth.can('Locations.edit'))
const canCreate = computed(() => !auth.viewAs && auth.can('Locations.create'))
const canDelete = computed(() => !auth.viewAs && auth.can('Locations.delete'))

// Its own tabs, then the tabs other modules add to a location (ModuleDefinition.extraTabs), then History.
const tabs = useExtraTabs('Locations', (): DetailsTab[] => [
  { key: 'overview', label: t('locations.tabs.overview') },
  { key: 'details', label: t('locations.tabs.details') },
  { key: 'users', label: t('locations.tabs.users'), count: loc.value?.counts.users_here ?? null },
  { key: 'history', label: t('locations.tabs.history') },
])

// The tab is in ?tab= and a tab change is a history entry (useTabQuery); in a record dialog the dialog keeps it.
const editing = ref(false)
const urlTab = useTabQuery(() => tabs.value.map((x) => x.key))
const tab = computed({
  get: () => (embedded.value ? (props.embedTab ?? 'overview') : urlTab.value),
  set: (v: string) => {
    if (embedded.value) emit('update:embedTab', v)
    else urlTab.value = v
    if (v !== 'details') editing.value = false
  },
})
watch(tabs, (list) => embedded.value && emit('tabs', list), { immediate: true })

const breadcrumb = computed<Crumb[]>(() => {
  const l = loc.value
  if (!l) return []
  return [
    { label: t('locations.list.title'), to: orgPath(slug.value, '/locations') },
    ...l.ancestors.map((a) => ({ label: a.label, to: a.reachable ? pathOf(a.uuid ?? String(a.id)) : undefined, disabled: !a.reachable })),
    { label: l.name },
  ]
})

const status = computed(() => {
  const s = loc.value?.status
  if (!s) return null
  return s.key === 'inactive' ? { label: t('locations.status.inactive'), cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/60' } : { label: t('locations.status.active'), cls: 'bg-c1/15 text-foreground', dot: 'bg-c1' }
})

const moreItems = computed<MenuItem[]>(() => [
  { id: 'copy', label: t('locations.more.copy'), icon: 'Link' },
  { id: 'history', label: t('locations.more.history'), icon: 'History' },
  ...(canDelete.value && loc.value && !loc.value.is_root ? [{ separator: true }, { id: 'delete', label: t('locations.more.delete'), icon: 'Trash2', destructive: true }] : []),
])

async function onMore(it: MenuItem) {
  if (it.id === 'copy') {
    const url = window.location.href
    try {
      await navigator.clipboard.writeText(url)
    } catch {
      // Copying is a convenience; the toast still shows the link.
    }
    toast(t('locations.toast.linkCopied'), url, 'Link')
  } else if (it.id === 'history') tab.value = 'history'
}

function startEdit() {
  editing.value = true
  tab.value = 'details'
  editing.value = true
}

function addChild() {
  const l = loc.value
  if (!l) return
  void openForm('locations.create', { lock: { parent_id: l.uuid }, title: t('locations.new.titleUnder', { parent: l.name }) }, {
    // From a record dialog the new location opens in a dialog on top, so the page underneath stays.
    onCreated: (u: string) => (embedded.value && openRecordTab('Locations', u, 'details') ? load(true) : router.push({ path: pathOf(u), query: { tab: 'details' } })),
  })
}

function onDeleted() {
  toast(t('locations.toast.deleted'), t('locations.toast.deletedHelp'), 'Trash2')
  const parent = loc.value?.ancestors.at(-1)
  void router.push(parent?.reachable ? pathOf(parent.uuid ?? String(parent.id)) : orgPath(slug.value, '/locations'))
}

function onSaved(next: LocationView) {
  loc.value = next
  updatedAt.value = Date.now()
  editing.value = false
}

function navigate(to: RouteLocationRaw) {
  void router.push(to)
}
/** Another location: its page, or, from inside a record dialog, a dialog on top. */
function openLocation(u: string, on?: 'users') {
  if (embedded.value) {
    openRecordTab('Locations', u, on)
    return
  }
  navigate(on ? { path: pathOf(u), query: { tab: on } } : pathOf(u))
}
</script>

<template>
  <div v-if="failed !== null && !loc" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="MapPinOff" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ failed === 403 ? t('locations.page.outOfReach') : t('locations.page.notFound') }}</h2>
    <p class="text-sm text-muted-foreground">{{ failed === 403 ? t('locations.page.outOfReachHelp') : failed === 404 ? t('locations.page.notFoundHelp') : t('locations.page.failed') }}</p>
    <Button class="mt-2" variant="outline" @click="navigate(orgPath(slug, '/locations'))"><Icon name="ArrowLeft" :size="14" />{{ t('locations.page.all') }}</Button>
  </div>
  <div v-else-if="!loc" class="page-detail grid gap-4" role="status" :aria-label="t('locations.page.loading')">
    <Skeleton class="h-6 w-64" /><Skeleton class="h-11 w-96" /><Skeleton class="h-9 w-80" /><Skeleton class="h-40 w-full" />
  </div>
  <CoreModulePage
    v-else
    :tabs="tabs"
    record-module="Locations"
    :active-tab="tab"
    :bare="embedded"
    :endpoint="`/locations/${loc.uuid}/activity`"
    :activity-fetcher="locationActivityFetcher"
    :record="loc"
    :breadcrumb="breadcrumb"
    :title="loc.name"
    :icon="typeIcon(loc.location_type?.code)"
    :solid-icon="loc.is_root"
    :code="loc.code"
    :type-label="typeLabel(loc.location_type?.code, loc.location_type?.label)"
    :status="status"
    :updated-at="updatedAt"
    :refreshing="loading"
    :more-items="moreItems"
    module="locations"
    :uuid="loc.uuid"
    @update:active-tab="tab = $event"
    @refresh="load(true)"
    @navigate="navigate"
    @more="onMore"
    @deleted="onDeleted"
  >
    <template #actions>
      <Button v-if="canEdit && tab !== 'details'" variant="outline" @click="startEdit"><Icon name="Pencil" :size="14" />{{ t('locations.actions.edit') }}</Button>
      <Button v-if="canCreate" @click="addChild"><Icon name="CirclePlus" :size="14" />{{ t('locations.actions.addChild') }}</Button>
    </template>
    <template #default="{ tab: current }">
      <LocationOverview v-if="current === 'overview'" :loc="loc" :uuid="loc.uuid" @tab="tab = $event" @open="(u: string) => openLocation(u)" />
      <LocationDetails v-else-if="current === 'details'" v-model:editing="editing" :loc="loc" :can-edit="canEdit" @saved="onSaved" />
      <LocationUsers v-else-if="current === 'users'" :key="loc.uuid" :loc="loc" :updated-at="updatedAt" @changed="load(true)" @open="(u: string) => openLocation(u, 'users')" />
    </template>
  </CoreModulePage>
</template>
