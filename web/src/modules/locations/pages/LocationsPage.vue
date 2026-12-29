<script setup lang="ts">
import { locationsClient } from '@/modules/locations/pages/lib'
import { AvatarStack } from '@/components/app/avatar'
import { KpiTile } from '@/components/app/kpi-tile'
import { ListCard, ListRows, useQuickFilter } from '@/components/app/list-card'
import { EmptyState } from '@/components/app/states'
import { StatusPill } from '@/components/app/status-pill'
import { toast } from '@/components/app/toast'
import { buildTree, flattenTree, type TreeKey } from '@/app/lib/tree'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { Tooltip } from '@/components/ui/tooltip'
import { useListQuery } from '@/app/composables/useListQuery'
import { openForm } from '@/app/forms'
import { ApiError } from '@/app/lib/api'
import { NotSavedYet } from '@/app/lib/held'
import { orgPath } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { locationColumns, type LocationNode } from '@/modules/locations/pages/columns'
import { editBody, locationsApi, STATUS_ACTIVE, STATUS_INACTIVE, typeIcon, type TreeResponse, type TreeRow } from '@/modules/locations/pages/lib'

/*
 * /:org/locations (prototype LocationsPage): KPIs, then one ListCard: toolbar, All / Active / Inactive
 * quick tabs and the tree as ListRows (the identity column is indented per level, the status folds right). The whole
 * tree comes at once (params[tree]), so the card has no page footer; search and filters mark matches and the tree
 * keeps them with their ancestors, dimmed.
 */
const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const orgs = useOrgStore()

const canCreate = computed(() => !auth.viewAs && auth.can('Locations.create'))
const canEdit = computed(() => !auth.viewAs && auth.can('Locations.edit'))
const slug = computed(() => orgs.slug ?? '')

// The response carries more than rows (KPIs, tab counts); keep it beside them.
const extra = ref<TreeResponse | null>(null)
const list = useListQuery<TreeRow>('/locations/list', {
  noun: t('locations.list.noun'),
  sorts: [
    { value: 'name', label: t('locations.list.sorts.name') },
    { value: 'users_count', label: t('locations.list.sorts.users') },
    { value: 'code', label: t('locations.list.sorts.code') },
  ],
  perPage: 500,
  fetcher: async (ep, q, signal) => {
    const res = await locationsApi.tree(ep, q, signal)
    extra.value = res
    return res
  },
})

const tabs = computed(() => [
  { value: 'all', label: t('locations.list.tabs.all'), count: extra.value?.counts?.all ?? null },
  { value: STATUS_ACTIVE, label: t('locations.list.tabs.active'), count: extra.value?.counts?.active ?? null },
  { value: STATUS_INACTIVE, label: t('locations.list.tabs.inactive'), count: extra.value?.counts?.inactive ?? null },
])
const quick = useQuickFilter(list, 'status_id')

const filtering = computed(() => list.search.value.trim().length > 0 || list.activeCount.value > 0)
const kpis = computed(() => extra.value?.kpis)

// The tree: open branches are page state (the roots start open); a search or filter opens every branch that leads to a match.
const tree = computed(() => buildTree(list.rows.value))
const open = ref(new Set<TreeKey>())
let seeded = false
watch(tree, (tr) => {
  if (seeded || !list.rows.value.length) return
  seeded = true
  open.value = new Set(tr.roots.filter((r) => tr.children.has(r)))
}, { immediate: true })
const nodes = computed<LocationNode[]>(() => flattenTree(tree.value, { open: open.value, filtering: filtering.value, isMatch: (r) => !!r.matched }))
const isOpen = (key: TreeKey) => filtering.value || open.value.has(key)
function toggle(key: TreeKey) {
  if (filtering.value) return
  const next = new Set(open.value)
  if (!next.delete(key)) next.add(key)
  open.value = next
}
const allOpen = computed(() => tree.value.parents.length > 0 && tree.value.parents.every((k) => open.value.has(k)))
const toggleAll = () => (open.value = allOpen.value ? new Set() : new Set(tree.value.parents))

const columns = computed(() => locationColumns(t))
const baseMeta = (n: LocationNode) => [n.row.code, n.row.region].filter(Boolean).join(' · ')
const rowKey = (n: LocationNode) => n.key

const go = (row: TreeRow, tabKey?: string) => router.push({ path: orgPath(slug.value, `/locations/${row.uuid}`), query: tabKey ? { tab: tabKey } : {} })

function menu(l: TreeRow): MenuItem[] {
  const items: MenuItem[] = [
    { id: 'open', label: t('locations.menu.open'), icon: 'ArrowUpRight' },
    { id: 'users', label: t('locations.menu.users'), icon: 'Users' },
  ]
  if (canCreate.value || (canEdit.value && !l.is_root)) items.push({ separator: true })
  if (canCreate.value) items.push({ id: 'child', label: t('locations.menu.addChild'), icon: 'CirclePlus' })
  if (canEdit.value && !l.is_root) {
    const on = l.status === 'active'
    items.push({ id: 'status', label: t(on ? 'locations.menu.deactivate' : 'locations.menu.activate'), icon: on ? 'Ban' : 'CircleCheck', destructive: on })
  }
  return items
}

function newLocation(parent?: TreeRow) {
  const p = parent ?? list.rows.value.find((r) => r.is_root) ?? list.rows.value[0]
  // under a chosen location the parent is locked; "New location" from the toolbar starts at the root, which can change.
  void openForm(
    'locations.create',
    parent ? { lock: { parent_id: parent.uuid }, title: t('locations.new.titleUnder', { parent: parent.name }) } : p ? { prefill: { parent_id: p.id } } : {},
    { onCreated: (uuid: string) => router.push({ path: orgPath(slug.value, `/locations/${uuid}`), query: { tab: 'details' } }) },
  )
}

async function toggleStatus(l: TreeRow) {
  const on = l.status === 'active'
  try {
    await locationsClient().edit(l.uuid, editBody(l, { status_id: Number(on ? STATUS_INACTIVE : STATUS_ACTIVE) }))
    toast(t(on ? 'locations.toast.deactivated' : 'locations.toast.activated', { name: l.name }), on ? t('locations.toast.deactivatedHelp') : '', on ? 'Ban' : 'CircleCheck')
    list.refresh()
  } catch (e) {
    if (e instanceof NotSavedYet) return // it waits for approval, and said so
    toast(e instanceof ApiError ? e.message : t('locations.toast.failed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}

function onMenu(l: TreeRow, it: MenuItem) {
  if (it.id === 'open') void go(l)
  else if (it.id === 'users') void go(l, 'users')
  else if (it.id === 'child') newLocation(l)
  else if (it.id === 'status') void toggleStatus(l)
}

const subtitle = computed(() => (auth.viewAs ? t('locations.list.subtitleViewAs', { name: auth.viewAs.name.split(' ')[0] }) : t('locations.list.subtitle', { org: orgs.current?.name ?? '' })))
const clearAll = () => void list.reset()
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('locations.list.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ subtitle }}</p>
      </div>
    </div>

    <div class="grid grid-cols-2 gap-2 [&>*]:min-w-0">
      <KpiTile :label="t('locations.list.kpis.locations')" icon="MapPin" :value="kpis?.locations ?? 0" :hint="t('locations.list.kpis.locationsHint', { active: kpis?.active ?? 0, branches: kpis?.branches ?? 0 })" />
      <KpiTile :label="t('locations.list.kpis.users')" icon="Users" :value="kpis?.users_assigned ?? 0" :hint="t('locations.list.kpis.usersHint')" :delay="60" />
    </div>

    <ListCard v-model:quick="quick" :list="list" :tabs="tabs" :footer="false">
      <template #actions>
        <Tooltip :content="allOpen ? t('locations.list.collapseAll') : t('locations.list.expandAll')" side="left">
          <Button variant="ghost" size="sm" class="w-8 px-0" :disabled="filtering" :aria-label="allOpen ? t('locations.list.collapseAll') : t('locations.list.expandAll')" @click="toggleAll"><Icon :name="allOpen ? 'ChevronsDownUp' : 'ChevronsUpDown'" :size="15" /></Button>
        </Tooltip>
        <Button v-if="canCreate" size="sm" @click="newLocation()"><Icon name="Plus" :size="15" />{{ t('locations.list.newShort') }}<span class="hidden sm:inline"> {{ t('locations.list.newLong') }}</span></Button>
      </template>
      <ListRows v-if="nodes.length" :list="list" :rows="nodes" :columns="columns" :row-key="rowKey" :base-meta="baseMeta" :meta-label="t('locations.fields.code')" :row-class="(n) => (n.dim ? 'opacity-55' : '')" @open="(n) => go(n.row)">
        <template #icon="{ row: n }">
          <span class="flex items-center gap-1">
            <button v-if="n.kids" type="button" :disabled="filtering" class="grid h-10 w-6 place-items-center rounded text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-60" :aria-expanded="isOpen(n.key)" :aria-label="t(isOpen(n.key) ? 'treeTable.collapse' : 'treeTable.expand', { name: n.row.name })" @click.stop="toggle(n.key)"><Icon name="ChevronRight" :size="14" :class="['transition-transform duration-200', isOpen(n.key) && 'rotate-90']" /></button>
            <span v-else class="w-6"></span>
            <span :class="['grid h-10 w-10 place-items-center rounded-lg', n.row.is_root ? 'bg-primary text-primary-foreground' : 'bg-primary/10 text-primary']"><Icon :name="typeIcon(n.row.type_code)" :size="17" /></span>
          </span>
        </template>
        <template #cell-users="{ row: n }"><AvatarStack :names="n.row.users.map((p) => p.name)" :total="n.row.users_count" /></template>
        <template #cell-status="{ row: n }"><StatusPill :status="n.row.status" map="locationStatus" /></template>
        <template #actions="{ row: n }">
          <DropdownMenu :items="menu(n.row)" @select="onMenu(n.row, $event)">
            <template #trigger><Button variant="ghost" size="icon-sm" :aria-label="t('locations.list.actionsFor', { name: n.row.name })"><Icon name="EllipsisVertical" :size="15" /></Button></template>
          </DropdownMenu>
        </template>
      </ListRows>
      <EmptyState v-else variant="list" icon="MapPinOff" :title="t('locations.list.noMatch')" :description="t('locations.list.noMatchHint')" :action="{ label: t('locations.list.clear'), onClick: clearAll }" />
    </ListCard>
  </div>
</template>
