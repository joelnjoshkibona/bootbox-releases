<script setup lang="ts">
import { rolesClient } from '@/modules/roles/pages/roles'
import { backend } from '@/app/backend'
import { AvatarStack } from '@/components/app/avatar'
import { KpiTile } from '@/components/app/kpi-tile'
import { Meter } from '@/components/app/motion'
import { ListCard, ListRows, useQuickFilter, type ListColumn, type QuickTab } from '@/components/app/list-card'
import { EmptyState } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { useListQuery } from '@/app/composables/useListQuery'
import { openForm } from '@/app/forms'
import { orgPath } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { roleIcon } from '@/modules/roles/pages/roleIcon'
import { duplicateRole, type RoleKpis, type RoleRow } from '@/modules/roles/pages/roles'
import { usePreviewRole } from '@/modules/roles/pages/usePreviewRole'

/*
 * /:org/roles (prototype RolesPage): KPIs, then one ListCard: toolbar, All / Main / Custom quick tabs (the
 * `type` filter, kept in sync with the Filters dialog) and the roles as ListRows with priority columns (permission
 * coverage, users, type, visible menus). One row shape at every width: no cards/table toggle. Opening a row goes to
 * the details page.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { preview } = usePreviewRole()

const kpis = ref<RoleKpis | null>(null)
const LS = useListQuery<RoleRow>('/roles/list', {
  noun: t('roles.noun'),
  sorts: [
    { value: 'default', label: t('roles.sorts.default') },
    { value: 'name', label: t('roles.sorts.name') },
    { value: 'permissions', label: t('roles.sorts.permissions') },
    { value: 'users', label: t('roles.sorts.users') },
  ],
  defaultSort: 'default',
  defaultOrder: 'asc',
  fetcher: async (_endpoint, query, signal) => {
    const res = await rolesClient().list(query, signal)
    if (res.kpis) kpis.value = res.kpis
    return res
  },
})

const canCreate = computed(() => auth.can('Roles.create'))
const canPreview = computed(() => backend().capabilities.viewAs && auth.feature('view_as') && auth.can('Users.impersonate'))
const open = (r: RoleRow, tab?: string) => void router.push({ path: orgPath(String(route.params.org), `/roles/${r.uuid}`), query: tab ? { tab } : {} })

/* All / Main / Custom: the quick view of the `type` filter */
const tabs = computed<QuickTab[]>(() => [
  { value: 'all', label: t('roles.tabs.all'), count: kpis.value?.roles },
  { value: 'main', label: t('roles.tabs.main'), count: kpis.value?.main },
  { value: 'custom', label: t('roles.tabs.custom'), count: kpis.value?.custom },
])
const quick = useQuickFilter(LS, 'type')

/* Priority columns (prototype `cols`): identity = role; type folds to a title badge; permissions, users and menus fold into the meta line */
const columns = computed<ListColumn<RoleRow>[]>(() => [
  { key: 'name', label: t('roles.columns.role'), identity: true, priority: 1, min: 240, sort: 'name', text: (r) => r.name },
  { key: 'type', label: t('roles.columns.type'), priority: 4, min: 90, fold: 'badge', text: (r) => (r.is_main ? t('roles.type.main') : t('roles.type.custom')), variant: (r) => (r.is_main ? 'secondary' : 'outline') },
  { key: 'perms', label: t('roles.columns.permissions'), priority: 2, min: 200, fold: 'meta', sort: 'permissions', text: (r) => t('roles.meta.permissions', { n: r.perms_count, total: r.perms_total }) },
  { key: 'menus', label: t('roles.columns.menus'), priority: 5, min: 80, fold: 'meta', right: true, text: (r) => t('roles.meta.menus', { n: r.menus_visible, total: r.menus_total }) },
  { key: 'users', label: t('roles.columns.users'), priority: 3, min: 110, fold: 'meta', sort: 'users', text: (r) => t('roles.user', { n: r.holders_count }, r.holders_count) },
])

const menuFor = (r: RoleRow): MenuItem[] => [
  { id: 'open', label: t('roles.rowMenu.open'), icon: 'ArrowUpRight' },
  { id: 'perms', label: t('roles.rowMenu.perms'), icon: 'KeyRound' },
  { id: 'users', label: t('roles.rowMenu.users'), icon: 'Users' },
  ...(canPreview.value && !r.locked ? [{ id: 'preview', label: t('roles.rowMenu.preview'), icon: 'ScanEye' }] : []),
  ...(canCreate.value ? [{ separator: true }, { id: 'dup', label: t('roles.rowMenu.duplicate'), icon: 'Copy' }] : []),
]
async function onMenu(r: RoleRow, it: MenuItem) {
  if (it.id === 'open') open(r)
  else if (it.id === 'perms' || it.id === 'users') open(r, it.id)
  else if (it.id === 'preview') preview(r)
  else if (it.id === 'dup') {
    try {
      const copy = await duplicateRole(r.uuid)
      toast(t('roles.duplicated'), t('roles.duplicatedBody', { name: copy.name }), 'Copy')
      open(copy)
    } catch {
      toast(t('roles.duplicateFailed'), { tone: 'danger', icon: 'CircleAlert' })
    }
  }
}

function newRole() {
  // the form says what was made; the new role opens on its permissions.
  void openForm('roles.create', {}, { onCreated: (role: RoleRow) => open(role, 'perms') })
}
const pct = (r: RoleRow) => (r.perms_total ? (r.perms_count / r.perms_total) * 100 : 0)
const barBg = 'background:color-mix(in oklab,var(--c1) 18%,hsl(var(--card)))'
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div>
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('roles.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('roles.subtitle') }}</p>
    </div>
    <div class="grid grid-cols-2 gap-2 lg:grid-cols-4 [&>*]:min-w-0">
      <KpiTile :label="t('roles.kpi.roles')" :value="kpis?.roles ?? 0" icon="Shield" :hint="t('roles.kpi.rolesHint', { main: kpis?.main ?? 0, custom: kpis?.custom ?? 0 })" />
      <KpiTile :label="t('roles.kpi.users')" :value="kpis?.users ?? 0" icon="Users" :hint="t('roles.kpi.usersHint')" :delay="60" />
      <KpiTile :label="t('roles.kpi.withCustom')" :value="kpis?.with_custom_role ?? 0" icon="MapPin" :hint="t('roles.kpi.withCustomHint')" :delay="120" />
      <KpiTile :label="t('roles.kpi.direct')" :value="kpis?.direct_grants ?? 0" icon="UserRound" tone="warn" :hint="t('roles.kpi.directHint')" :delay="180" />
    </div>

    <div v-if="LS.error.value && !LS.rows.value.length" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-10 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('roles.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="LS.load()">{{ t('roles.retry') }}</Button>
    </div>
    <ListCard v-else v-model:quick="quick" :list="LS" :tabs="tabs">
      <template #actions><Button v-if="canCreate" size="sm" @click="newRole"><Icon name="Plus" :size="15" />{{ t('roles.new') }}<span class="hidden sm:inline">{{ t('roles.newRole') }}</span></Button></template>
      <ListRows v-if="LS.rows.value.length" :list="LS" :rows="LS.rows.value" :columns="columns" :row-key="(r) => r.uuid" :base-meta="(r) => r.description ?? ''" @open="open($event)">
        <template #icon="{ row }"><span :class="['grid h-10 w-10 place-items-center rounded-lg', row.locked ? 'bg-primary text-primary-foreground' : 'bg-primary/10 text-primary']"><Icon :name="roleIcon(row)" :size="17" /></span></template>
        <template #cell-name="{ row }"><span class="inline-flex items-center gap-1.5">{{ row.name }}<Icon v-if="row.locked" name="Lock" :size="11" class="text-muted-foreground" :aria-label="t('roles.locked')" /></span></template>
        <template #cell-perms="{ row }">
          <div class="flex items-center gap-2">
            <div class="h-1.5 flex-1 overflow-hidden rounded-full" :style="barBg"><Meter :value="pct(row)" fill="bg-c1" /></div>
            <span class="w-12 shrink-0 text-right text-xs tnum text-muted-foreground">{{ row.perms_count }}/{{ row.perms_total }}</span>
          </div>
        </template>
        <template #cell-users="{ row }"><AvatarStack :names="row.holders_preview ?? []" :total="row.holders_count" :max="3" show-count /></template>
        <template #actions="{ row }">
          <DropdownMenu :items="menuFor(row)" @select="onMenu(row, $event)"><template #trigger><Button variant="ghost" size="icon-sm" :aria-label="t('roles.actionsFor', { name: row.name })"><Icon name="EllipsisVertical" :size="15" /></Button></template></DropdownMenu>
        </template>
      </ListRows>
      <EmptyState v-else variant="list" icon="ShieldOff" :title="t('roles.empty.title')" :description="t('roles.empty.body')" :action="{ label: t('roles.empty.clear'), onClick: () => LS.clearAll() }" />
    </ListCard>
  </div>
</template>
