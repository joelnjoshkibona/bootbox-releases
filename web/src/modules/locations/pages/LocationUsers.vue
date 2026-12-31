<script setup lang="ts">
import { backend } from '@/app/backend'
import { locationsClient } from '@/modules/locations/pages/lib'
import { useApprovalGate } from '@/components/app/approvals'
import { ListCard, ListRows, ListShare, exportListFile, useQuickFilter } from '@/components/app/list-card'
import { approvalGateClient } from '@/components/app/record-actions/approvalGateClient'
import { EmptyState } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { Tooltip } from '@/components/ui/tooltip'
import { useListQuery } from '@/app/composables/useListQuery'
import { openModal } from '@/app/composables/useModal'
import { ApiError } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { useViewAsStore } from '@/app/stores/viewAs'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import AssignDialog from '@/modules/locations/pages/AssignDialog.vue'
import AssignSheet from '@/modules/locations/pages/AssignSheet.vue'
import { usersColumns } from '@/modules/locations/pages/columns'
import { locationsApi, type LocationView, type UsersResponse, type UserRow } from '@/modules/locations/pages/lib'
import { NotSavedYet } from '@/app/lib/held'

/*
 * Users tab (prototype LocationPage USERS): the users list scoped to this location, one ListCard: its own
 * search ("Search users or roles"), quick tabs All / Here / From above (inherited rows are one per user, shaded),
 * filters, sort, Export and Copy link. Its state (?q=, f[from], sort, page) is in the link. The page header refreshes.
 */
/** `updatedAt` moves when the page header refreshes (or assignments change): the list reloads with it. */
const props = defineProps<{ loc: LocationView; updatedAt?: number }>()
const emit = defineEmits<{ changed: []; open: [uuid: string] }>()
const { t, locale } = useI18n()
const auth = useAuthStore()
const orgs = useOrgStore()
const router = useRouter()
const viewAs = useViewAsStore()

// The response carries more than rows (quick-tab counts, the custom roles, who is here); keep it beside them.
const extra = ref<UsersResponse | null>(null)
const list = useListQuery<UserRow>('/locations/users', {
  noun: t('locations.users.noun'),
  sorts: [
    { value: 'name', label: t('locations.users.sorts.name') },
    { value: 'since', label: t('locations.users.sorts.since') },
  ],
  perPage: 25,
  // this tab is the module's users list scoped to the location; the scope reloads the list when the location changes.
  scope: () => ({ location: props.loc.uuid }),
  // The location is in the path of the users endpoint, so the scope filter does not travel as a filter.
  fetcher: async (_ep, query, signal) => {
    const filters = { ...(query.filters as Record<string, unknown>) }
    delete filters.location
    // The tab opens on the users assigned here; All (here and from above) is chosen, not the default.
    const from = filters.from as { value?: unknown } | undefined
    const picked = Array.isArray(from?.value) ? from.value[0] : from?.value
    if (!from) filters.from = { operator: 'in', value: ['here'] }
    else if (picked === 'all') delete filters.from
    const res = await locationsApi.users(props.loc.uuid, { ...query, filters }, signal)
    extra.value = res
    return res
  },
})

const tabs = computed(() => [
  { value: 'all', label: t('locations.users.tabs.all'), count: extra.value?.counts.all ?? null },
  { value: 'here', label: t('locations.users.tabs.here'), count: extra.value?.counts.here ?? null },
  { value: 'above', label: t('locations.users.tabs.above'), count: extra.value?.counts.above ?? null },
])
const quick = useQuickFilter(list, 'from', 'here')

// The tab's own search box: typing is local and debounced into ?q=; a link or Back that changes ?q= updates the box.
const text = ref(list.search.value)
let timer: ReturnType<typeof setTimeout> | null = null
watch(list.search, (v) => {
  if (!timer) text.value = v
})
function onSearch(v: string) {
  text.value = v
  if (timer) clearTimeout(timer)
  const commit = () => {
    timer = null
    void list.setSearch(v)
  }
  if (v === '') commit()
  else timer = setTimeout(commit, 250)
}
onBeforeUnmount(() => {
  if (timer) clearTimeout(timer)
})

const filtered = computed(() => list.search.value.trim() !== '' || list.activeCount.value > 0)
const columns = computed(() => usersColumns(t, locale.value))
const roles = computed(() => extra.value?.roles ?? [])
const hereIds = computed(() => extra.value?.here_user_ids ?? [])
/** the whole view as the API's CSV file. */
const exportUsers = () => exportListFile(`/locations/${props.loc.uuid}/users/export`, list)
/* Import from this tab: every row works at this location, as a form opened with settings fixes it */
const importOf = computed(() => ({ module: 'Users', noun: t('users.title'), context: { lock: { location_id: props.loc.uuid } }, fixed: [{ label: t('terms.location'), value: props.loc.name }] }))

const canAssign = computed(() => !auth.viewAs && auth.can('Users.manageRoles'))
const canViewAs = computed(() => backend().capabilities.viewAs && auth.feature('view_as') && !auth.viewAs && auth.can('Users.impersonate'))
const mine = computed(() => auth.user?.uuid)
const key = (a: UserRow) => (a.uuid ?? `${a.user.uuid}-${a.source?.uuid}`)
const reload = () => void list.load()
watch(() => props.updatedAt, reload)
function clearAll() {
  if (timer) clearTimeout(timer)
  timer = null
  text.value = ''
  void list.reset()
}

function menu(a: UserRow): MenuItem[] {
  const as: MenuItem[] = canViewAs.value && a.user.uuid !== mine.value ? [{ id: 'as', label: t('locations.users.viewAs'), icon: 'Eye' }] : []
  if (a.source) return [{ id: 'src', label: t('locations.users.openSource', { name: a.source.name }), icon: 'ArrowUpRight', disabled: !a.source.reachable }, ...as]
  return [
    { id: 'edit', label: canAssign.value ? t('locations.users.editRoles') : t('locations.users.seePermissions'), icon: 'ShieldCheck' },
    ...as,
    ...(canAssign.value ? [{ separator: true }, removeWaits.value ? { id: 'rm', label: t('locations.users.requestRemove'), icon: 'Stamp' } : { id: 'rm', label: t('locations.users.remove'), icon: 'UserMinus', destructive: true }] : []),
  ]
}

function openSheet(a: UserRow) {
  openModal(AssignSheet, { row: a, locationName: props.loc.name, roles: roles.value, canEdit: canAssign.value, onSaved: reload })
}
function openAssign() {
  openModal(AssignDialog, {
    locationUuid: props.loc.uuid,
    locationName: props.loc.name,
    roles: roles.value,
    excludeUserIds: hereIds.value,
    onAssigned: () => {
      emit('changed')
    },
  })
}

// the organization's Owner may have put this behind an approval: then it is asked for (a user's own removal never waits)
const REMOVE = 'Users.removeFromLocation'
const removeWaits = computed(() => auth.waits(REMOVE))
const { gate } = useApprovalGate(approvalGateClient())
const askToRemove = (a: UserRow): Promise<void> => gate(REMOVE, { type: 'UserLocations', id: a.uuid!, label: `${a.user.name} · ${props.loc.name}` }, () => remove(a, false))

async function remove(a: UserRow, ask = true): Promise<void> {
  if (ask && removeWaits.value && a.user.uuid !== mine.value) return askToRemove(a)
  try {
    await locationsClient().removeAssignment(a.uuid!)
    toast(t('locations.users.removed', { loc: props.loc.name }), t('locations.users.removedHelp', { name: a.user.name }), 'UserMinus')
    emit('changed')
  } catch (e) {
    // switched on since this page loaded
    if (ask && e instanceof ApiError && e.status === 409) return askToRemove(a)
    if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('locations.toast.failed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}

async function startViewAs(a: UserRow) {
  try {
    await viewAs.start({ mode: 'user', user_uuid: a.user.uuid, location_uuid: props.loc.uuid }, router.currentRoute.value.fullPath)
    toast(t('locations.users.viewingAs', { name: a.user.name }), t('locations.users.viewingAsHelp'), 'Eye')
    void router.push(orgPath(orgs.slug ?? '', ''))
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('locations.toast.failed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}

function onSelect(a: UserRow, it: MenuItem) {
  if (it.id === 'src' && a.source) emit('open', a.source.uuid)
  else if (it.id === 'edit') openSheet(a)
  else if (it.id === 'as') void startViewAs(a)
  else if (it.id === 'rm') void remove(a)
}
</script>

<template>
  <p class="text-sm text-muted-foreground">{{ t('locations.users.intro', { name: loc.name }) }}</p>
  <ListCard v-model:quick="quick" :list="list" :tabs="tabs" :search="text" :placeholder="t('locations.users.search')" :refresh="false" @update:search="onSearch">
    <template #actions>
      <ListShare :export-fn="exportUsers" :import-of="importOf" />
      <Button v-if="canAssign" size="sm" :aria-label="t('locations.users.assign')" @click="openAssign"><Icon name="UserPlus" :size="15" /><span class="hidden sm:inline">{{ t('locations.users.assign') }}</span></Button>
    </template>
    <p v-if="list.error.value && !list.rows.value.length" class="p-4 text-sm text-destructive">{{ t('locations.users.failed') }}</p>
    <ListRows v-else-if="list.rows.value.length" :list="list" :rows="list.rows.value" :columns="columns" :row-key="key" :base-meta="(a) => (a.source ? t('locations.users.inheritedFrom', { from: (a.sources ?? [a.source]).map((s) => s.name).join(', ') }) : (a.user.email ?? ''))" :row-class="(a) => (a.source ? 'bg-muted/30' : '')" :clickable="false" :actions-width="72">
      <template #icon="{ row: a }"><span class="grid h-10 w-10 place-items-center rounded-full bg-primary/10 text-xs font-semibold uppercase text-primary">{{ a.user.initials }}</span></template>
      <template #cell-user="{ row: a }"><span class="inline-flex items-center gap-1">{{ a.user.name }}<Tooltip v-if="a.is_primary && !a.source" :content="t('locations.users.primary')"><Icon name="Star" :size="12" class="text-warning" fill="currentColor" /></Tooltip></span></template>
      <template #cell-roles="{ row: a }">
        <div class="flex min-w-0 flex-wrap gap-1"><Badge v-for="r in a.roles_here" :key="r.uuid" variant="outline" class="max-w-full !whitespace-normal break-words"><Icon name="ShieldPlus" :size="11" class="shrink-0" /><span class="min-w-0">{{ r.name }}</span></Badge><span v-if="!a.roles_here.length" class="text-xs text-muted-foreground">{{ t('locations.users.none') }}</span></div>
      </template>
      <template #cell-ov="{ row: a }">
        <span v-if="a.granted.length" class="mr-1 inline-flex items-center gap-1 rounded-md bg-primary/10 px-1.5 py-0.5 text-[11px] font-medium text-primary" :title="a.granted.join(', ')">{{ t('locations.users.granted', { n: a.granted.length }) }}</span>
        <span v-if="a.denied.length" class="inline-flex items-center gap-1 rounded-md bg-destructive/10 px-1.5 py-0.5 text-[11px] font-medium text-destructive" :title="a.denied.join(', ')">{{ t('locations.users.denied', { n: a.denied.length }) }}</span>
        <span v-if="!a.granted.length && !a.denied.length" class="text-muted-foreground">–</span>
      </template>
      <template #actions="{ row: a }">
        <Tooltip v-if="canViewAs && a.user.uuid !== mine" :content="t('locations.users.viewAs')" side="left"><Button variant="ghost" size="icon-sm" :aria-label="t('locations.users.viewAsName', { name: a.user.name })" @click="startViewAs(a)"><Icon name="Eye" :size="15" /></Button></Tooltip>
        <DropdownMenu :items="menu(a)" @select="onSelect(a, $event)"><template #trigger><Button variant="ghost" size="icon-sm" :aria-label="t('locations.list.actionsFor', { name: a.user.name })"><Icon name="EllipsisVertical" :size="15" /></Button></template></DropdownMenu>
      </template>
    </ListRows>
    <EmptyState v-else variant="list" icon="UsersRound" :title="filtered ? t('locations.users.noMatch') : t('locations.users.emptyTitle')" :description="t('locations.users.emptyHint')" :action="filtered ? { label: t('locations.list.clear'), onClick: clearAll } : undefined" />
  </ListCard>
</template>
