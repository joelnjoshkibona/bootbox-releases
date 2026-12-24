<script setup lang="ts">
import { intl } from '@/app/i18n'
import { backend } from '@/app/backend'
import { Avatar } from '@/components/app/avatar'
import { KpiTile } from '@/components/app/kpi-tile'
import { Meter } from '@/components/app/motion'
import { MenuVisibilityTree } from '@/components/app/menu-visibility-tree'
import { CoreModulePage, useExtraTabs, useTabQuery, type DetailsTab } from '@/components/app/module-page'
import { PermissionMatrix } from '@/components/app/permission-matrix'
import { LeaveGuardDialog, SaveBar } from '@/components/app/save-bar'
import { menuVisible } from '@/components/app/sidebar'
import { toast } from '@/components/app/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import type { MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { useLeaveGuard } from '@/app/composables/useLeaveGuard'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { openModal } from '@/app/composables/useModal'
import { NotSavedYet } from '@/app/lib/held'
import { orgPath } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import CopyPermissionsDialog from '@/modules/roles/pages/CopyPermissionsDialog.vue'
import EditRoleDialog from '@/modules/roles/pages/EditRoleDialog.vue'
import { roleActivityFetcher } from '@/modules/roles/pages/roleActivity'
import RoleUsers from '@/modules/roles/pages/RoleUsers.vue'
import { roleIcon } from '@/modules/roles/pages/roleIcon'
import { duplicateRole, roleCatalog, roleHolders, roleView, saveRolePermissions, type RoleCatalog, type RoleHolder, type RoleRow } from '@/modules/roles/pages/roles'
import { usePreviewRole } from '@/modules/roles/pages/usePreviewRole'

/*
 * /:org/roles/:uuid (prototype RolePage): a role's details. Overview, Permissions (PermissionMatrix), Menus
 * (MenuVisibilityTree), Users and History, in ?tab=. The two editing tabs share ONE staged draft: SaveBar shows what
 * was added and removed and who it affects, Save is one PUT /roles/{uuid}/permissions, and leaving with staged changes
 * asks first. Inside a record dialog (`embedId`, `embedTab`) it shows only the open tab and tells the dialog
 * its name and tabs (`meta`, `tabs`); editing works as on the page: Edit sits in the dialog's footer, the save bar
 * stays, and closing the dialog with staged changes asks first. A role saved to a new address tells the dialog
 * (`update:embedId`).
 */
const props = defineProps<{ embedId?: string; embedTab?: string }>()
const emit = defineEmits<{ 'update:embedTab': [tab: string]; 'update:embedId': [id: string]; tabs: [tabs: DetailsTab[]]; meta: [meta: { title: string }] }>()
const preview = computed(() => !!props.embedId)
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { preview: previewRole } = usePreviewRole()

const uuid = computed(() => String(props.embedId ?? route.params.uuid))
const slug = computed(() => String(route.params.org))
const role = ref<RoleRow | null>(null)
const loading = ref(true)
const notFound = ref(false)
const failed = ref(false)
const refreshing = ref(false)
const updatedAt = ref(Date.now())
const catalog = ref<RoleCatalog | null>(null)
const catalogFailed = ref(false)
const holders = ref<RoleHolder[]>([])
const holdersFailed = ref(false)
const saving = ref(false)

/* ---- the staged draft */
const draft = ref<string[]>([])
const reseed = () => (draft.value = [...(role.value?.permissions ?? [])])
const diff = computed(() => {
  const saved = role.value?.permissions ?? []
  return { add: draft.value.filter((p) => !saved.includes(p)), remove: saved.filter((p) => !draft.value.includes(p)) }
})
const dirty = computed(() => diff.value.add.length + diff.value.remove.length > 0)

usePageTitle(() => (preview.value ? null : role.value?.name)) // the top bar names the role, like the prototype
watch(
  () => role.value?.name,
  (name) => name && preview.value && emit('meta', { title: name }),
  { immediate: true },
)
const canEdit = computed(() => auth.can('Roles.edit'))
const ro = computed(() => !role.value || role.value.locked || !canEdit.value)
const roReason = computed(() => (role.value?.locked ? t('roles.perms.locked') : t('roles.perms.readonly')))
const menusReason = computed(() => (role.value?.locked ? t('roles.menus.locked') : t('roles.menus.readonly')))

async function load(quiet = false) {
  if (!quiet) loading.value = true
  failed.value = false
  notFound.value = false
  try {
    const r = await roleView(uuid.value)
    role.value = r
    if (!dirty.value || !quiet) reseed()
    updatedAt.value = Date.now()
  } catch (e) {
    const status = (e as { status?: number }).status
    if (status === 404) notFound.value = true
    else failed.value = true
  } finally {
    loading.value = false
  }
  if (role.value) {
    void loadHolders()
    void loadCatalog()
  }
}
async function loadHolders() {
  holdersFailed.value = false
  try {
    holders.value = await roleHolders(uuid.value)
  } catch {
    holdersFailed.value = true
  }
}
async function loadCatalog() {
  catalogFailed.value = false
  try {
    catalog.value = await roleCatalog()
  } catch {
    catalogFailed.value = true
  }
}
onMounted(() => void load())
/* the first save on a shared main role answers with the organization's own copy (a new uuid; the old one now 404s here). */
const dirtyBefore = (staged: string[]) => staged.length !== draft.value.length || staged.some((p) => !draft.value.includes(p))
let adopted: string | null = null
function adoptUuid(next?: string) {
  if (!next || next === uuid.value) return
  adopted = next
  if (preview.value) {
    // In a record dialog the dialog holds the address (?open=): it takes the new id; the draft is already saved.
    emit('update:embedId', next)
    return
  }
  const staged = [...draft.value]
  reseed() // nothing unsaved at the moment of the move, so the leave guard stays out of it
  void router.replace({ path: orgPath(slug.value, `/roles/${next}`), query: route.query, hash: route.hash }).finally(() => {
    if (dirtyBefore(staged)) draft.value = staged // ticks staged while the Edit dialog saved the description come along
  })
}
watch(uuid, (now) => {
  if (adopted === now) {
    // Same role, new address: the data is already current, so no curtain; only the lists keyed by uuid are refetched.
    adopted = null
    void loadHolders()
    return
  }
  holders.value = []
  void load()
})
async function refresh() {
  refreshing.value = true
  try {
    await load(true)
  } finally {
    refreshing.value = false
  }
}

/* ---- save, discard, leave guard */
async function saveDraft() {
  if (!role.value || saving.value) return
  saving.value = true
  try {
    const n = holders.value.length || role.value.holders_count
    const res = await saveRolePermissions(role.value.uuid, draft.value)
    role.value = { ...role.value, ...res, permissions: res.permissions ?? draft.value }
    reseed()
    adoptUuid(res.uuid) // the draft is saved (dirty is false), so the leave guard lets this through
    toast(t('roles.save.toast'), n ? t('roles.save.toastUsers', { n }, n) : t('roles.save.toastNobody'), 'Shield')
  } catch (e) {
    if (e instanceof NotSavedYet) {
      if (e.sent) reseed() // the request holds the change
      throw e
    }
    toast(t('roles.save.failed'), { tone: 'danger', icon: 'CircleAlert' })
    throw e
  } finally {
    saving.value = false
  }
}
const guard = useLeaveGuard(dirty, { save: saveDraft, discard: reseed })

/* ---- tabs */
// Its own tabs, then the tabs other modules add to a role (ModuleDefinition.extraTabs), then History.
const tabs = useExtraTabs('Roles', (): DetailsTab[] => [
  { key: 'overview', label: t('roles.tabsDetail.overview') },
  { key: 'perms', label: t('roles.tabsDetail.perms'), count: draft.value.length },
  { key: 'menus', label: t('roles.tabsDetail.menus') },
  { key: 'users', label: t('roles.tabsDetail.users'), count: role.value ? (holders.value.length || role.value.holders_count) : null },
  { key: 'history', label: t('roles.tabsDetail.history') },
])
const urlTab = useTabQuery(() => tabs.value.map((x) => x.key))
const tab = computed({
  get: () => (preview.value ? (props.embedTab ?? 'overview') : urlTab.value),
  set: (v: string) => (preview.value ? emit('update:embedTab', v) : (urlTab.value = v)),
})

watch(tabs, (list) => preview.value && emit('tabs', list), { immediate: true })

/* ---- numbers */
const total = computed(() => catalog.value?.permissions.length ?? role.value?.perms_total ?? 0)
const applied = computed(() => draft.value.length)
const pct = computed(() => (total.value ? Math.round((applied.value / total.value) * 100) : 0))
const menusVisible = computed(() => (catalog.value ? catalog.value.menus.filter((m) => menuVisible(m, draft.value)).length : (role.value?.menus_visible ?? 0)))
const menusTotal = computed(() => catalog.value?.menus.length ?? role.value?.menus_total ?? 0)
const locations = computed(() => new Set(holders.value.flatMap((h) => h.locations.map((l) => l.uuid))).size)
const directCount = computed(() => holders.value.filter((h) => h.direct_count > 0).length)
// Each module by the name a user knows it by (its menu's label, else its key in words: "ApiKeys" reads "Api keys"), in
// one color: a bar per module is a share, not a series, and a red one read as an error (2026-11-25 review)
const words = (key: string) => key.replace(/([a-z0-9])([A-Z])/g, '$1 $2').replace(/^./, (c) => c.toUpperCase()).replace(/ ([A-Z])(?=[a-z])/g, (_, c: string) => ` ${c.toLowerCase()}`)
const byModule = computed(() => {
  const mods = new Map<string, { total: number; n: number; label: string }>()
  for (const p of catalog.value?.permissions ?? []) {
    const m = mods.get(p.module) ?? { total: 0, n: 0, label: '' }
    m.total++
    if (draft.value.includes(p.name)) m.n++
    if (!m.label && p.menu) m.label = p.menu
    mods.set(p.module, m)
  }
  return [...mods].map(([mod, v]) => ({ mod, ...v, label: v.label || words(mod), pct: Math.round((v.n / v.total) * 100), color: 'var(--c1)' }))
})
const matrixItems = computed(() => (catalog.value?.permissions ?? []).map((p) => ({ name: p.name, label: p.label, module: p.module, ...(p.menu ? { menu: { label: p.menu, icon: p.menu_icon } } : {}) })))
const affects = computed(() => {
  const n = holders.value.length || role.value?.holders_count || 0
  return t('roles.save.affects', { n }, n)
})
const date = (iso?: string) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '–')

/* ---- header actions */
const canPreview = computed(() => backend().capabilities.viewAs && auth.feature('view_as') && auth.can('Users.impersonate'))
const moreItems = computed<MenuItem[]>(() => {
  const r = role.value
  if (!r || preview.value) return []
  return [
    { id: 'link', label: t('roles.more.copyLink'), icon: 'Link' },
    ...(canEdit.value && !r.locked ? [{ id: 'copy', label: t('roles.more.copyFrom'), icon: 'CopyPlus' }] : []),
    ...(auth.can('Roles.create') ? [{ id: 'duplicate', label: t('roles.more.duplicate'), icon: 'Copy' }] : []),
    { id: 'history', label: t('roles.more.history'), icon: 'History' },
    ...(auth.can('Roles.delete') && !r.is_main ? [{ separator: true }, { id: 'delete', label: t('roles.more.delete'), icon: 'Trash2', destructive: true }] : []),
  ]
})
async function onMore(it: MenuItem) {
  const r = role.value
  if (!r) return
  if (it.id === 'link') {
    try {
      await navigator.clipboard.writeText(`${location.origin}${route.fullPath}`)
    } catch {
      /* clipboard unavailable: the toast still shows the address */
    }
    toast(t('roles.linkCopied'), `${location.host}${route.fullPath}`, 'Link')
  } else if (it.id === 'copy') {
    openModal(CopyPermissionsDialog, {
      role: r,
      draft: [...draft.value],
      onStage: (names: string[], from: RoleRow) => {
        draft.value = names
        tab.value = 'perms'
        toast(t('roles.copy.toast'), t('roles.copy.toastBody', { name: from.name }), 'Copy')
      },
    })
  } else if (it.id === 'duplicate') {
    try {
      const copy = await duplicateRole(r.uuid)
      toast(t('roles.duplicated'), t('roles.duplicatedBody', { name: copy.name }), 'Copy')
      void router.push(orgPath(slug.value, `/roles/${copy.uuid}`))
    } catch (e) {
      if (!(e instanceof NotSavedYet)) toast(t('roles.duplicateFailed'), { tone: 'danger', icon: 'CircleAlert' })
    }
  } else if (it.id === 'history') tab.value = 'history'
}
function edit() {
  if (!role.value) return
  openModal(EditRoleDialog, {
    role: role.value,
    onSaved: (saved: RoleRow) => {
      role.value = { ...role.value!, uuid: saved.uuid ?? role.value!.uuid, name: saved.name, description: saved.description, updated_at: saved.updated_at, updater: saved.updater }
      adoptUuid(saved.uuid)
      toast(t('roles.edit.toast'), t('roles.edit.toastBody'), 'Shield')
    },
  })
}
function onDeleted() {
  toast(t('roles.deleted.toast'), t('roles.deleted.body', { name: role.value?.name ?? '' }), 'Trash2')
  reseed() // a deleted role has nothing left to save: leaving must not ask
  void router.push(orgPath(slug.value, '/roles'))
}

const activityFetcher = roleActivityFetcher(
  (k, p) => t(k, p ?? {}),
  () => locale.value,
  () => role.value?.name ?? '',
)
const record = computed(() => role.value as unknown as Record<string, unknown> | null)
const breadcrumb = computed(() => [{ label: t('roles.breadcrumb'), to: orgPath(slug.value, '/roles') }, { label: role.value?.name ?? '…' }])
</script>

<template>
  <div v-if="notFound" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="ShieldOff" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ t('roles.notFound.title') }}</h2>
    <p class="text-sm text-muted-foreground">{{ t('roles.notFound.body') }}</p>
    <Button class="mt-2" variant="outline" @click="router.push(orgPath(slug, '/roles'))"><Icon name="ArrowLeft" :size="14" />{{ t('roles.notFound.back') }}</Button>
  </div>
  <div v-else-if="failed" class="mx-auto grid max-w-md justify-items-center gap-3 py-16 text-center" role="alert">
    <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('roles.loadFailed') }}</p>
    <Button variant="outline" size="sm" @click="load()">{{ t('roles.retry') }}</Button>
  </div>
  <div v-else :class="['grid w-full grid-cols-[minmax(0,1fr)] gap-4', !preview && 'page-detail']">
    <CoreModulePage
      v-model:active-tab="tab"
      :loading="loading"
      :bare="preview"
      :tabs="tabs"
      record-module="Roles"
      :endpoint="`/roles/${uuid}/activity`"
      :activity-fetcher="activityFetcher"
      :breadcrumb="breadcrumb"
      :title="role?.name"
      :icon="role ? roleIcon(role) : undefined"
      :solid-icon="role?.locked"
      :record="record"
      :updated-at="updatedAt"
      :refreshing="refreshing"
      :more-items="moreItems"
      module="roles"
      :uuid="role?.uuid"
      @refresh="refresh"
      @more="onMore"
      @deleted="onDeleted"
    >
      <template #meta>
        <template v-if="role">
          <Badge :variant="role.is_main ? 'secondary' : 'outline'">{{ role.is_main ? t('roles.type.mainRole') : t('roles.type.customRole') }}</Badge>
          <Badge v-if="role.locked" variant="secondary"><Icon name="Lock" :size="11" />{{ t('roles.locked') }}</Badge>
          <span class="tnum">{{ t('roles.header.permissionsOf', { n: applied, total }) }}</span>
        </template>
      </template>
      <template #actions>
        <Button v-if="role && canPreview && !role.locked" variant="outline" @click="previewRole(role)"><Icon name="ScanEye" :size="14" /><span class="hidden sm:inline">{{ t('roles.header.preview') }}</span><span class="sm:hidden">{{ t('roles.header.previewShort') }}</span></Button>
        <Button v-if="role && canEdit && !role.locked" variant="outline" :aria-label="t('roles.header.editAria')" @click="edit"><Icon name="Pencil" :size="14" /><span class="hidden sm:inline">{{ t('roles.header.edit') }}</span></Button>
      </template>
      <template #default="{ tab: current }">
        <template v-if="role">
          <!-- OVERVIEW -->
          <template v-if="current === 'overview'">
            <div class="grid grid-cols-2 gap-2 lg:grid-cols-4 [&>*]:min-w-0">
              <KpiTile :label="t('roles.overview.permissions')" :value="applied" :unit="`/${total}`" icon="KeyRound">
                <div class="mt-2 h-1.5 overflow-hidden rounded-full" style="background: color-mix(in oklab, var(--c1) 18%, hsl(var(--card)))"><Meter :value="pct" fill="bg-c1" /></div>
              </KpiTile>
              <KpiTile :label="t('roles.overview.menusVisible')" :value="menusVisible" :unit="`/${menusTotal}`" icon="ListTree" :hint="t('roles.overview.menusHint')" :delay="60" />
              <KpiTile :label="t('roles.overview.users')" :value="holders.length || role.holders_count" icon="Users" :hint="role.is_main ? t('roles.overview.asMain') : t('roles.overview.atLocations', { n: locations }, locations)" :delay="120" />
              <KpiTile :label="t('roles.overview.direct')" :value="directCount" icon="UserRound" tone="warn" :hint="t('roles.overview.directHint')" :delay="180" />
            </div>
            <div class="grid grid-cols-1 gap-3 lg:grid-cols-3 [&>*]:min-w-0">
              <Card class="kpi lg:col-span-2" style="animation-delay: 200ms">
                <div class="p-4">
                  <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold">{{ t('roles.overview.byModule') }}</h3>
                    <Button variant="ghost" size="sm" class="-mr-2 h-7" @click="tab = 'perms'">{{ t('roles.overview.edit') }}<Icon name="ChevronRight" :size="13" /></Button>
                  </div>
                  <div v-if="catalog" class="mt-3 grid gap-2.5">
                    <div v-for="(b, i) in byModule" :key="b.mod" role="link" tabindex="0" class="group grid cursor-pointer gap-1 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" @click="tab = 'perms'" @keydown.enter="tab = 'perms'">
                      <div class="flex items-center justify-between gap-3 text-xs"><span class="truncate font-medium group-hover:underline">{{ b.label }}</span><span class="tnum text-muted-foreground">{{ b.n }}/{{ b.total }}</span></div>
                      <div class="h-2 overflow-hidden rounded-full bg-muted"><Meter :value="b.pct" fill="" :delay="Math.min(i, 12) * 40" :style="{ background: b.color }" /></div>
                    </div>
                  </div>
                  <div v-else-if="catalogFailed" class="mt-3 flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('roles.loadFailed') }}<Button variant="outline" size="sm" @click="loadCatalog">{{ t('roles.retry') }}</Button></div>
                  <div v-else class="mt-3 grid gap-3" aria-hidden="true"><div v-for="n in 5" :key="n" class="h-5 animate-pulse rounded bg-muted"></div></div>
                </div>
              </Card>
              <Card class="kpi" style="animation-delay: 260ms">
                <div class="p-4">
                  <h3 class="text-sm font-semibold">{{ t('roles.overview.about') }}</h3>
                  <p class="mt-2 text-sm">{{ role.description }}</p>
                  <div class="mt-3 rounded-lg bg-muted/60 p-2.5 text-xs text-muted-foreground">
                    <p v-if="role.locked" class="flex gap-2"><Icon name="Lock" :size="13" class="mt-px shrink-0" />{{ t('roles.overview.lockedNote') }}</p>
                    <p v-else-if="role.is_main" class="flex gap-2"><Icon name="Shield" :size="13" class="mt-px shrink-0" />{{ t('roles.overview.mainNote') }}</p>
                    <p v-else class="flex gap-2"><Icon name="MapPin" :size="13" class="mt-px shrink-0" />{{ t('roles.overview.customNote') }}</p>
                  </div>
                  <dl class="mt-3 grid grid-cols-[6.5rem_minmax(0,1fr)] gap-x-3 gap-y-1.5 border-t pt-3 text-xs">
                    <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="CalendarPlus" :size="12" />{{ t('roles.overview.created') }}</dt><dd class="tnum">{{ date(role.created_at) }}</dd>
                    <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="UserRound" :size="12" />{{ t('roles.overview.createdBy') }}</dt><dd class="truncate">{{ role.creator?.name || t('roles.overview.system') }}</dd>
                    <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="CalendarClock" :size="12" />{{ t('roles.overview.updated') }}</dt><dd class="tnum">{{ date(role.updated_at) }}</dd>
                    <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="UserRound" :size="12" />{{ t('roles.overview.updatedBy') }}</dt><dd class="truncate">{{ role.updater?.name || t('roles.overview.system') }}</dd>
                  </dl>
                  <div class="mt-3 flex items-center justify-between border-t pt-3">
                    <h3 class="text-sm font-semibold">{{ t('roles.overview.usersTitle') }}</h3>
                    <Button variant="ghost" size="sm" class="-mr-2 h-7" @click="tab = 'users'">{{ t('roles.overview.all') }}<Icon name="ChevronRight" :size="13" /></Button>
                  </div>
                  <ul v-if="holders.length" class="mt-2 grid gap-2">
                    <li v-for="h in holders.slice(0, 4)" :key="h.uuid" class="flex items-center gap-2.5">
                      <Avatar :name="h.name" />
                      <div class="min-w-0 flex-1"><p class="truncate text-sm font-medium">{{ h.name }}</p><p class="truncate text-xs text-muted-foreground">{{ h.locations.length ? h.locations.map((l) => l.name).join(', ') : h.email || h.phone }}</p></div>
                    </li>
                  </ul>
                  <p v-else-if="!holdersFailed" class="mt-2 text-sm text-muted-foreground">{{ t('roles.overview.nobody') }}</p>
                </div>
              </Card>
            </div>
          </template>

          <!-- PERMISSIONS -->
          <Card v-else-if="current === 'perms'" class="kpi">
            <div class="p-4">
              <PermissionMatrix v-if="catalog" v-model="draft" :permissions="matrixItems" :readonly="ro" :readonly-reason="roReason">
                <template #intro><p class="mb-3 text-xs text-muted-foreground">{{ t('roles.perms.intro') }}</p></template>
              </PermissionMatrix>
              <div v-else-if="catalogFailed" class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('roles.loadFailed') }}<Button variant="outline" size="sm" @click="loadCatalog">{{ t('roles.retry') }}</Button></div>
              <div v-else class="grid gap-3" aria-hidden="true"><div v-for="n in 4" :key="n" class="h-24 animate-pulse rounded-lg bg-muted"></div></div>
            </div>
          </Card>

          <!-- MENUS -->
          <Card v-else-if="current === 'menus'" class="kpi">
            <div class="p-4">
              <template v-if="catalog">
                <p v-if="ro" class="mb-3 flex items-center gap-2 rounded-lg bg-muted/60 p-2.5 text-xs text-muted-foreground"><Icon :name="role.locked ? 'Lock' : 'Eye'" :size="13" />{{ menusReason }}</p>
                <p v-else class="mb-3 text-xs text-muted-foreground">{{ t('roles.menus.intro') }}</p>
                <MenuVisibilityTree v-model="draft" :menus="catalog.menus" :readonly="ro" />
              </template>
              <div v-else-if="catalogFailed" class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('roles.loadFailed') }}<Button variant="outline" size="sm" @click="loadCatalog">{{ t('roles.retry') }}</Button></div>
              <div v-else class="grid gap-2" aria-hidden="true"><div v-for="n in 6" :key="n" class="h-10 animate-pulse rounded-lg bg-muted"></div></div>
            </div>
          </Card>

          <!-- Users (the holders as a scoped list card; a preview sheet points to the full page) -->
          <RoleUsers v-else-if="current === 'users'" :key="role.uuid" :role="role" :updated-at="updatedAt" />
        </template>
      </template>
    </CoreModulePage>
    <SaveBar :dirty="dirty" :added="diff.add.length" :removed="diff.remove.length" :affects="affects" :saving="saving" :save-label="auth.waits('Roles.edit') ? t('forms.requestSave') : undefined" @save="saveDraft().catch(() => undefined)" @discard="reseed" />
    <LeaveGuardDialog :guard="guard" :description="t('roles.save.leave', { name: role?.name ?? '', added: diff.add.length, removed: diff.remove.length })" />
  </div>
</template>
