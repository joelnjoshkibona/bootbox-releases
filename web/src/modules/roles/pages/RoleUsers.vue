<script setup lang="ts">
import { backend } from '@/app/backend'
import { ListCard, ListRows, ListShare, exportListFile, type ListColumn } from '@/components/app/list-card'
import { EmptyState } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { useListQuery } from '@/app/composables/useListQuery'
import { RECORD_DIALOG } from '@/app/composables/recordDialogContext'
import { recordModule } from '@/app/recordModules'
import { openRecordTab } from '@/components/app/record-dialog'
import { orgPath } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'
import { computed, inject, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { roleHoldersPage, type RoleHolder, type RoleRow } from '@/modules/roles/pages/roles'
import { usePreviewRole } from '@/modules/roles/pages/usePreviewRole'

/*
 * Users tab of a role (prototype RolePage Users): the role's holders as one scoped ListCard with its own
 * search ("Search users or locations"), the Direct grants filter, sort, Export and Copy link. Its state (?q=, f[direct],
 * sort, page) is in the link. Locations (custom roles) and direct grants fold into the meta line on narrow cards.
 */
/** `updatedAt` moves when the page header refreshes: the list reloads with it. */
const props = defineProps<{ role: RoleRow; updatedAt?: number }>()
const { t } = useI18n()
const auth = useAuthStore()
const router = useRouter()
const { viewUser } = usePreviewRole()
const slug = computed(() => String(router.currentRoute.value.params.org))

const list = useListQuery<RoleHolder>('/roles/holders', {
  noun: t('roles.users.noun'),
  sorts: [{ value: 'name', label: t('roles.users.sortName') }],
  perPage: 25,
  // the tab is the holders list scoped to this role; the scope reloads the list when the role changes.
  scope: () => ({ role: props.role.uuid }),
  // The role is in the path of the holders endpoint, so the scope filter does not travel as a filter.
  fetcher: async (_ep, query, signal) => {
    const filters = { ...(query.filters as Record<string, unknown>) }
    delete filters.role
    return roleHoldersPage(props.role.uuid, { ...query, filters }, signal)
  },
})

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
function clearAll() {
  if (timer) clearTimeout(timer)
  timer = null
  text.value = ''
  void list.reset()
}
watch(() => props.updatedAt, () => void list.load())

const filtered = computed(() => list.search.value.trim() !== '' || list.activeCount.value > 0)
const places = (h: RoleHolder) => h.locations.map((l) => l.name).join(', ')
// Priority columns: identity = user; locations (custom roles) and direct grants fold into the meta line
const columns = computed<ListColumn<RoleHolder>[]>(() => [
  { key: 'user', label: t('roles.users.colUser'), identity: true, priority: 1, min: 220, sort: 'name', text: (h) => h.name },
  ...(props.role.is_main ? [] : [{ key: 'locs', label: t('roles.users.colLocations'), priority: 2, min: 180, fold: 'meta', text: places } as ListColumn<RoleHolder>]),
  { key: 'direct', label: t('roles.users.colDirect'), priority: 3, min: 140, fold: 'meta', text: (h) => (h.direct.length ? t('roles.users.directN', { n: h.direct.length }) : '') },
])
/** the whole view as the API's CSV file. */
const exportUsers = () => exportListFile(`/roles/${props.role.uuid}/holders/export`, list)
const directNote = computed(() => list.rows.value.some((h) => h.direct.length))

const menu = (h: RoleHolder): MenuItem[] => [
  { id: 'user', label: props.role.is_main ? t('roles.users.changeMain') : t('roles.users.openUser'), icon: 'UserRound' },
  ...(h.locations.length ? [{ id: 'loc', label: t('roles.users.openLocation', { name: h.locations[0].name }), icon: 'MapPin' }] : []),
  ...(backend().capabilities.viewAs && auth.feature('view_as') && auth.can('Users.impersonate') && h.uuid !== auth.user?.uuid ? [{ id: 'as', label: t('roles.users.viewAs'), icon: 'Eye' }] : []),
]
function onSelect(h: RoleHolder, it: MenuItem) {
  if (it.id === 'user') void router.push(orgPath(slug.value, '/users'))
  else if (it.id === 'loc') openLocation(h.locations[0].uuid, 'overview')
  else if (it.id === 'as') viewUser(h.uuid, h.locations[0]?.uuid)
}
/** A location: its page, or, from inside a record dialog, a dialog on top, so the role's dialog stays. */
const inDialog = !!inject(RECORD_DIALOG, null)
function openLocation(uuid: string, tab: 'users' | 'overview' = 'users') {
  if (inDialog && recordModule('Locations')) {
    openRecordTab('Locations', uuid, tab)
    return
  }
  void router.push({ path: orgPath(slug.value, `/locations/${uuid}`), query: tab === 'users' ? { tab } : {} })
}
</script>

<template>
  <p class="text-sm text-muted-foreground">{{ role.is_main ? t('roles.users.mainHelp', { name: role.name }) : t('roles.users.customHelp', { name: role.name }) }}</p>
  <ListCard :list="list" :search="text" :placeholder="t('roles.users.search')" :refresh="false" @update:search="onSearch">
    <template #actions>
      <ListShare :export-fn="exportUsers" />
      <Button variant="outline" size="sm" :aria-label="role.is_main ? t('roles.users.manageUsers') : t('roles.users.assign')" @click="router.push(orgPath(slug, role.is_main ? '/users' : '/locations'))"><Icon :name="role.is_main ? 'Users' : 'MapPin'" :size="15" /><span class="hidden sm:inline">{{ role.is_main ? t('roles.users.manageUsers') : t('roles.users.assign') }}</span></Button>
    </template>
    <p v-if="list.error.value && !list.rows.value.length" class="p-4 text-sm text-destructive">{{ t('roles.users.loadFailed') }}</p>
    <ListRows v-else-if="list.rows.value.length" :list="list" :rows="list.rows.value" :columns="columns" :row-key="(h) => h.uuid" :base-meta="(h) => h.email || h.phone || ''" :clickable="false" :actions-width="40">
      <template #icon="{ row: h }"><span class="grid h-10 w-10 place-items-center rounded-full bg-primary/10 text-xs font-semibold uppercase text-primary">{{ h.initials }}</span></template>
      <template #cell-locs="{ row: h }">
        <div class="flex flex-wrap gap-1"><button v-for="l in h.locations" :key="l.uuid" type="button" class="relative z-10 inline-flex items-center gap-1 rounded-md bg-primary/10 px-1.5 py-0.5 text-[11px] font-medium text-primary hover:underline" @click.stop="openLocation(l.uuid)"><Icon name="MapPin" :size="11" />{{ l.name }}</button></div>
      </template>
      <template #cell-direct="{ row: h }">
        <div class="flex flex-wrap gap-1"><span v-for="d in h.direct" :key="d" class="inline-flex items-center gap-1 rounded-md bg-warning/15 px-1.5 py-0.5 text-[11px] font-medium text-warning"><Icon name="UserRound" :size="11" />+ {{ d }}</span><span v-if="!h.direct.length" class="text-xs text-muted-foreground">{{ t('roles.users.none') }}</span></div>
      </template>
      <template #actions="{ row: h }">
        <DropdownMenu :items="menu(h)" @select="onSelect(h, $event)"><template #trigger><Button variant="ghost" size="icon-sm" :aria-label="t('roles.users.actions', { name: h.name })"><Icon name="EllipsisVertical" :size="15" /></Button></template></DropdownMenu>
      </template>
    </ListRows>
    <EmptyState v-else variant="list" icon="UserRoundX" :title="filtered ? t('roles.users.noMatch') : t('roles.users.emptyTitle')" :description="filtered ? t('roles.users.noMatchHint') : role.is_main ? t('roles.users.emptyMain') : t('roles.users.emptyCustom')" :action="filtered ? { label: t('roles.users.clear'), onClick: clearAll } : undefined" />
  </ListCard>
  <p v-if="directNote" class="text-xs text-muted-foreground">{{ t('roles.users.directNote') }}</p>
</template>
